/**
 * Centre de sécurité MCP : vue d'ensemble, intégrité et anomalies, activité de tous les tokens
 * (consultation seule) et réglages en lecture.
 */
import { useState, useEffect, useCallback } from '@wordpress/element';
import { Button, Spinner, ToggleControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { ConfirmModal, EmergencyLock } from '../components/McpSecurity';

const { restBase, nonce } = window.G2RDOptionsData || {};
const API     = `${ restBase }g2rd/v1`;
const HEADERS = { 'X-WP-Nonce': nonce };

const VIEWS = {
	overview: __( 'Vue d\'ensemble', 'g2rd' ),
	security: __( 'Intégrité et anomalies', 'g2rd' ),
	activity: __( 'Tâches et historique', 'g2rd' ),
	settings: __( 'Intégrations et quotas', 'g2rd' ),
};

const QUOTA_LABELS = {
	ip:    __( 'Adresse IP', 'g2rd' ),
	token: __( 'Token', 'g2rd' ),
	user:  __( 'Utilisateur', 'g2rd' ),
	tool:  __( 'Outil', 'g2rd' ),
	write: __( 'Écritures', 'g2rd' ),
};

const call = ( path, options = {} ) => apiFetch( { url: `${ API }/${ path }`, headers: HEADERS, ...options } );

// Les dates MCP sont enregistrées en UTC, sans fuseau.
const formatDate = ( value ) => ( value ? new Date( `${ value.replace( ' ', 'T' ) }Z` ).toLocaleString( 'fr-FR' ) : '—' );

const Tag = ( { tone, children } ) => <span className={ `g2rd-tag g2rd-tag--${ tone }` }>{ children }</span>;

const YesNo = ( { value, yes = __( 'Oui', 'g2rd' ), no = __( 'Non', 'g2rd' ) } ) => (
	value === null || value === undefined ? '—' : <Tag tone={ value ? 'success' : 'neutral' }>{ value ? yes : no }</Tag>
);

function Section( { title, desc, children } ) {
	return (
		<section className="g2rd-section">
			<h3 className="g2rd-section__title">{ title }</h3>
			{ desc && <p className="g2rd-section__desc">{ desc }</p> }
			{ children }
		</section>
	);
}

function Table( { head, rows, empty } ) {
	if ( ! rows.length ) {
		return <p className="g2rd-muted g2rd-muted--italic">{ empty }</p>;
	}

	return (
		<table className="widefat striped g2rd-table">
			<thead><tr>{ head.map( ( cell ) => <th key={ cell }>{ cell }</th> ) }</tr></thead>
			<tbody>
				{ rows.map( ( row, i ) => <tr key={ i }>{ row.map( ( cell, j ) => <td key={ j }>{ cell }</td> ) }</tr> ) }
			</tbody>
		</table>
	);
}

/**
 * Charge une ou plusieurs routes ; `reload` les relit.
 *
 * @param {string[]} paths  Routes sous g2rd/v1, liste stable.
 * @param {Function} notify (type, message).
 */
function useRoutes( paths, notify ) {
	const [ data, setData ] = useState( null );
	const key = paths.join( '|' );

	const reload = useCallback( () => Promise.all( key.split( '|' ).map( ( path ) => call( path ) ) )
		.then( setData )
		.catch( ( err ) => notify( 'error', err?.message || __( 'Erreur lors du chargement.', 'g2rd' ) ) ), [ key, notify ] );

	useEffect( () => { reload(); }, [ reload ] );

	return [ data, reload ];
}

function Overview( { ask, notify } ) {
	const [ data, reload ] = useRoutes( [ 'mcp-center/overview' ], notify );
	const [ version, setVersion ] = useState( 0 );

	if ( ! data ) return <div className="g2rd-loading"><Spinner /></div>;
	const [ state ] = data;

	// EmergencyLock garde son propre état : on le recrée après un changement fait ici.
	const refresh = () => {
		setVersion( ( v ) => v + 1 );
		return reload();
	};

	const setLock = async ( level ) => {
		try {
			await call( 'mcp-lock', { method: 'POST', data: { level } } );
		} catch ( err ) {
			notify( 'error', err?.message || __( 'Le verrou n\'a pas changé.', 'g2rd' ) );
		}
		refresh();
	};

	// Le verrou d'abord : il coupe l'accès même si la révocation échoue ensuite.
	const revokeAll = async ( lockFirst ) => {
		const failures = [];
		if ( lockFirst ) {
			await call( 'mcp-lock', { method: 'POST', data: { level: 'all' } } ).catch( () => failures.push( __( 'le verrou n\'a pas changé', 'g2rd' ) ) );
		}
		await call( 'mcp-tokens/revoke-all', { method: 'POST', data: { user_id: 0 } } ).catch( () => failures.push( __( 'la révocation a échoué', 'g2rd' ) ) );
		if ( failures.length ) {
			/* translators: %s: list of failed steps. */
			notify( 'error', sprintf( __( 'Attention : %s.', 'g2rd' ), failures.join( ', ' ) ) );
		} else {
			notify( 'success', lockFirst ? __( 'Accès bloqué et tous les tokens révoqués.', 'g2rd' ) : __( 'Tous les tokens du site sont révoqués.', 'g2rd' ) );
		}
		refresh();
	};

	const confirmRevoke = ( lockFirst ) => ask( {
		title: lockFirst ? __( 'Tout refuser et révoquer ?', 'g2rd' ) : __( 'Révoquer tous les tokens du site ?', 'g2rd' ),
		lines: [
			...( lockFirst ? [ __( 'Toutes les requêtes des agents sont refusées jusqu\'au retour à la normale.', 'g2rd' ) ] : [] ),
			__( 'Les tokens de tous les utilisateurs sont révoqués, définitivement.', 'g2rd' ),
			__( 'Chaque agent devra être reconfiguré avec un nouveau token.', 'g2rd' ),
		],
		yes:  lockFirst ? __( 'Bloquer et révoquer', 'g2rd' ) : __( 'Tout révoquer', 'g2rd' ),
		word: __( 'RÉVOQUER', 'g2rd' ),
		run:  () => revokeAll( lockFirst ),
	} );

	const toggle = ( active ) => ask( {
		title: active ? __( 'Réactiver le MCP ?', 'g2rd' ) : __( 'Désactiver le MCP ?', 'g2rd' ),
		lines: active
			? [ __( 'Les tokens non révoqués retrouvent leurs droits.', 'g2rd' ) ]
			: [
				__( 'Toutes les requêtes des agents sont refusées.', 'g2rd' ),
				__( 'L\'API Abilities de WordPress est aussi concernée.', 'g2rd' ),
			],
		yes:  active ? __( 'Réactiver', 'g2rd' ) : __( 'Désactiver', 'g2rd' ),
		run:  () => setLock( active ? 'off' : 'all' ),
	} );

	const diagnose = async () => {
		try {
			await call( 'mcp-audit/integrity' );
		} catch ( err ) {
			notify( 'error', err?.message || __( 'Le diagnostic a échoué.', 'g2rd' ) );
		}
		reload();
	};

	const tiles = [
		[ __( 'Serveur MCP', 'g2rd' ), state.lock === 'all' ? __( 'Désactivé', 'g2rd' ) : __( 'Actif', 'g2rd' ) ],
		[ __( 'Environnement', 'g2rd' ), state.environment ],
		[ __( 'Tokens actifs', 'g2rd' ), state.active_tokens ],
		[ __( 'Refus (24 h)', 'g2rd' ), state.denied_24h ],
		[ __( 'Verrou', 'g2rd' ), { off: __( 'Normal', 'g2rd' ), writes: __( 'Écritures gelées', 'g2rd' ), all: __( 'Tout bloqué', 'g2rd' ) }[ state.lock ] ],
		[ __( 'Confirmations en attente', 'g2rd' ), state.pending ],
	];

	return (
		<>
			<Section title={ __( 'État du MCP', 'g2rd' ) }>
				<div className="g2rd-bulk">
					{ tiles.map( ( [ label, value ] ) => (
						<div key={ label } className="g2rd-bulk__zone">
							<p>{ label }</p>
							<h4>{ value }</h4>
						</div>
					) ) }
				</div>
			</Section>
			<Section title={ __( 'Activation et diagnostic', 'g2rd' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'MCP activé', 'g2rd' ) }
					checked={ state.lock !== 'all' }
					disabled={ state.lock_minimum === 'all' }
					onChange={ toggle }
				/>
				<Table
					head={ [ __( 'Contrôle', 'g2rd' ), __( 'Résultat', 'g2rd' ) ] }
					rows={ [
						[ __( 'HTTPS exigé', 'g2rd' ), <YesNo value={ state.https_required } /> ],
						[ __( 'Verrou imposé par wp-config.php', 'g2rd' ), <YesNo value={ state.lock_minimum !== 'off' } /> ],
						[ __( 'Journal intègre', 'g2rd' ), state.integrity === null ? __( 'Pas encore vérifié', 'g2rd' ) : <YesNo value={ state.integrity } /> ],
					] }
				/>
				<Button variant="secondary" onClick={ diagnose }>{ __( 'Lancer le diagnostic', 'g2rd' ) }</Button>
			</Section>
			<EmergencyLock key={ version } ask={ ask } notify={ notify } />
			<Section
				title={ __( 'Coupure complète', 'g2rd' ) }
				desc={ __( 'Pour une fuite ou un doute sérieux.', 'g2rd' ) }
			>
				<div className="g2rd-row">
					<Button variant="primary" isDestructive onClick={ () => confirmRevoke( true ) }>{ __( 'Tout refuser et révoquer…', 'g2rd' ) }</Button>
					<Button variant="secondary" isDestructive onClick={ () => confirmRevoke( false ) }>{ __( 'Révoquer tous les tokens…', 'g2rd' ) }</Button>
				</div>
			</Section>
		</>
	);
}

function Security( { ask, notify } ) {
	const [ data, reload ] = useRoutes( [ 'mcp-audit/integrity', 'mcp-anomalies' ], notify );

	if ( ! data ) return <div className="g2rd-loading"><Spinner /></div>;
	const [ report, { anomalies } ] = data;

	const rebase = () => ask( {
		title: __( 'Repartir de la dernière entrée ?', 'g2rd' ),
		lines: [
			__( 'À faire seulement après avoir examiné la rupture.', 'g2rd' ),
			__( 'La décision est inscrite au journal et la purge reprend.', 'g2rd' ),
		],
		yes: __( 'J\'ai examiné, repartir', 'g2rd' ),
		run: async () => {
			try {
				await call( 'mcp-audit/integrity', { method: 'POST' } );
			} catch ( err ) {
				notify( 'error', err?.message || __( 'La référence n\'a pas changé.', 'g2rd' ) );
			}
			reload();
		},
	} );

	const severity = {
		critical: [ 'danger', __( 'Critique', 'g2rd' ) ],
		high:     [ 'danger', __( 'Élevée', 'g2rd' ) ],
		medium:   [ 'warning', __( 'Moyenne', 'g2rd' ) ],
	};
	const types = {
		brute_force:  __( 'Refus répétés depuis une adresse', 'g2rd' ),
		high_denial:  __( 'Taux de refus élevé d\'un token', 'g2rd' ),
		volume_spike: __( 'Pic de requêtes', 'g2rd' ),
	};

	return (
		<>
			<Section
				title={ __( 'Intégrité du journal', 'g2rd' ) }
				desc={ __( 'Détection seulement : du code disposant des clés du site peut tout réécrire.', 'g2rd' ) }
			>
				<p role="status">
					{ report.valid
						? <Tag tone="success">{ __( 'Chaîne intacte', 'g2rd' ) }</Tag>
						/* translators: %s: audit entry id. */
						: <Tag tone="danger">{ sprintf( __( 'Chaîne rompue à l\'entrée %s : purge suspendue', 'g2rd' ), report.broken_at ?? '?' ) }</Tag> }
				</p>
				<div className="g2rd-row">
					<Button variant="secondary" onClick={ reload }>{ __( 'Vérifier à nouveau', 'g2rd' ) }</Button>
					{ ! report.valid && (
						<Button variant="secondary" isDestructive onClick={ rebase }>{ __( 'J\'ai examiné, repartir de la dernière entrée', 'g2rd' ) }</Button>
					) }
				</div>
			</Section>
			<Section title={ __( 'Anomalies', 'g2rd' ) } desc={ __( 'Calculées sur le journal, rafraîchies toutes les 5 minutes.', 'g2rd' ) }>
				<Table
					empty={ __( 'Aucune anomalie détectée.', 'g2rd' ) }
					head={ [ __( 'Gravité', 'g2rd' ), __( 'Signal', 'g2rd' ), __( 'Détail', 'g2rd' ) ] }
					rows={ anomalies.map( ( a ) => [
						<Tag tone={ severity[ a.severity ]?.[ 0 ] || 'neutral' }>{ severity[ a.severity ]?.[ 1 ] || a.severity }</Tag>,
						types[ a.type ] || a.type,
						<code className="g2rd-code-inline">{ Object.entries( a.detail || {} ).map( ( [ k, v ] ) => `${ k }: ${ v }` ).join( ', ' ) }</code>,
					] ) }
				/>
			</Section>
		</>
	);
}

function Activity( { notify } ) {
	const [ data ] = useRoutes( [ 'mcp-center/activity' ], notify );

	if ( ! data ) return <div className="g2rd-loading"><Spinner /></div>;
	const [ { jobs, operations, changes } ] = data;
	const who  = [ __( 'Créé', 'g2rd' ), __( 'Token', 'g2rd' ), __( 'Utilisateur', 'g2rd' ) ];
	const cell = ( row ) => [ formatDate( row.created_at ), row.token, row.user ];
	const code = ( value ) => <code className="g2rd-code-inline">{ value }</code>;

	return (
		<>
			<Section title={ __( 'Tâches', 'g2rd' ) } desc={ __( 'Consultation seule, tous tokens confondus. Les 20 dernières.', 'g2rd' ) }>
				<Table
					empty={ __( 'Aucune tâche.', 'g2rd' ) }
					head={ [ ...who, __( 'Avancement', 'g2rd' ), __( 'Échecs', 'g2rd' ), __( 'État', 'g2rd' ) ] }
					rows={ jobs.map( ( j ) => [ ...cell( j ), `${ j.done } / ${ j.total }`, j.failed, j.status ] ) }
				/>
			</Section>
			<Section title={ __( 'Opérations', 'g2rd' ) } desc={ __( 'Les 20 dernières demandes d\'écriture. La validation se fait dans l\'onglet File.', 'g2rd' ) }>
				<Table
					empty={ __( 'Aucune opération.', 'g2rd' ) }
					head={ [ ...who, __( 'Outil', 'g2rd' ), __( 'Risque', 'g2rd' ), __( 'État', 'g2rd' ) ] }
					rows={ operations.map( ( o ) => [ ...cell( o ), code( o.tool ), o.risk, o.status ] ) }
				/>
			</Section>
			<Section title={ __( 'Historique (30 jours)', 'g2rd' ) } desc={ __( 'Les valeurs avant et après restent chiffrées et ne sont pas affichées.', 'g2rd' ) }>
				<Table
					empty={ __( 'Aucun changement enregistré.', 'g2rd' ) }
					head={ [ ...who, __( 'Outil', 'g2rd' ), __( 'Cible', 'g2rd' ), __( 'Restauré', 'g2rd' ) ] }
					rows={ changes.map( ( c ) => [ ...cell( c ), code( c.tool ), c.object_id ? `#${ c.object_id }` : __( 'Réglage du site', 'g2rd' ), <YesNo value={ c.restored } /> ] ) }
				/>
			</Section>
		</>
	);
}

function Settings( { notify } ) {
	const [ data ] = useRoutes( [ 'mcp-center/settings' ], notify );

	if ( ! data ) return <div className="g2rd-loading"><Spinner /></div>;
	const [ { integrations, quotas } ] = data;
	const on = __( 'Activée', 'g2rd' );

	return (
		<>
			<Section title={ __( 'Intégrations', 'g2rd' ) } desc={ __( 'Les interrupteurs se règlent dans l\'onglet des modules.', 'g2rd' ) }>
				<Table
					empty={ __( 'Aucune extension reconnue.', 'g2rd' ) }
					head={ [ __( 'Extension', 'g2rd' ), __( 'Détectée', 'g2rd' ), __( 'Lecture', 'g2rd' ), __( 'Écriture', 'g2rd' ) ] }
					rows={ integrations.map( ( i ) => [
						i.version ? `${ i.name } ${ i.version }` : i.name,
						<YesNo value={ i.detected } />,
						<YesNo value={ i.read } yes={ on } no="—" />,
						<YesNo value={ i.write } yes={ on } no="—" />,
					] ) }
				/>
			</Section>
			<Section title={ __( 'Quotas par minute', 'g2rd' ) } desc={ __( 'Lecture seule : les valeurs se changent par le filtre g2rd_mcp_rate_limits.', 'g2rd' ) }>
				<Table
					head={ [ __( 'Limite', 'g2rd' ), __( 'Valeur', 'g2rd' ) ] }
					rows={ Object.entries( quotas ).map( ( [ kind, value ] ) => [ QUOTA_LABELS[ kind ] || kind, value ] ) }
				/>
			</Section>
		</>
	);
}

export function TabMcpCenter() {
	const [ view,    setView    ] = useState( 'overview' );
	const [ confirm, setConfirm ] = useState( null );
	const [ notice,  setNotice  ] = useState( null );
	const notify = useCallback( ( type, message ) => setNotice( { type, message } ), [] );
	const Panel  = { overview: Overview, security: Security, activity: Activity, settings: Settings }[ view ];

	return (
		<div className="g2rd-tab-content">
			<div className="g2rd-row">
				{ Object.entries( VIEWS ).map( ( [ key, label ] ) => (
					<Button
						key={ key }
						variant={ view === key ? 'primary' : 'secondary' }
						aria-current={ view === key ? 'true' : undefined }
						onClick={ () => {
							setNotice( null );
							setView( key );
						} }
					>
						{ label }
					</Button>
				) ) }
			</div>
			{ notice && (
				<div className={ `notice notice-${ notice.type } g2rd-notice-inline` } role="status">
					<p>{ notice.message }</p>
				</div>
			) }
			<Panel ask={ setConfirm } notify={ notify } />
			{ confirm && <ConfirmModal request={ confirm } onClose={ () => setConfirm( null ) } /> }
		</div>
	);
}
