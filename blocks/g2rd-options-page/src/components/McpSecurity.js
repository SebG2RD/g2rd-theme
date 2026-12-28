/**
 * Verrou d'urgence, révocation groupée et confirmation des actions sur les jetons MCP.
 */
import { useState, useEffect, useCallback } from '@wordpress/element';
import { Button, Modal, SelectControl, TextControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

const { restBase, nonce } = window.G2RDOptionsData || {};
const API     = `${ restBase }g2rd/v1`;
const HEADERS = { 'X-WP-Nonce': nonce };
const RANK    = { off: 0, writes: 1, all: 2 };

const LEVELS = {
	off: {
		tone:  'success',
		name:  __( 'Normal', 'g2rd' ),
		hint:  __( 'Lectures et écritures selon la portée de chaque token.', 'g2rd' ),
		title: __( 'Revenir à la normale ?', 'g2rd' ),
		yes:   __( 'Réactiver les accès', 'g2rd' ),
		lines: [
			__( 'Les tokens non révoqués retrouvent leurs droits.', 'g2rd' ),
			__( 'Les écritures déjà rejetées ne sont pas rejouées.', 'g2rd' ),
		],
	},
	writes: {
		tone:  'warning',
		name:  __( 'Écritures gelées', 'g2rd' ),
		hint:  __( 'Les agents lisent, mais ne modifient rien.', 'g2rd' ),
		title: __( 'Geler les écritures ?', 'g2rd' ),
		yes:   __( 'Geler les écritures', 'g2rd' ),
		lines: [
			__( 'Les agents peuvent encore lire.', 'g2rd' ),
			__( 'Une écriture en attente que vous validez pendant le gel est rejetée définitivement.', 'g2rd' ),
			__( 'L\'API Abilities de WordPress est aussi concernée, même pour un utilisateur connecté.', 'g2rd' ),
		],
	},
	all: {
		tone:  'danger',
		name:  __( 'Tout bloqué', 'g2rd' ),
		hint:  __( 'Aucune requête MCP n\'est acceptée.', 'g2rd' ),
		title: __( 'Bloquer tout accès MCP ?', 'g2rd' ),
		yes:   __( 'Tout bloquer', 'g2rd' ),
		lines: [
			__( 'Toutes les requêtes des agents sont refusées.', 'g2rd' ),
			__( 'Une écriture en attente que vous validez pendant le blocage est rejetée définitivement.', 'g2rd' ),
			__( 'L\'API Abilities de WordPress est aussi concernée, même pour un utilisateur connecté.', 'g2rd' ),
		],
	},
};

/**
 * Boîte de confirmation d'une action sur les jetons.
 *
 * @param {Object}   props
 * @param {Object}   props.request  { title, lines, yes, word?, run } ; word = mot à saisir.
 * @param {Function} props.onClose  Fermeture sans ou après action.
 */
export function ConfirmModal( { request, onClose } ) {
	const [ typed, setTyped ] = useState( '' );
	const locked = request.word && typed.trim().toUpperCase() !== request.word;

	return (
		<Modal title={ request.title } onRequestClose={ onClose } size="small">
			<ul className="g2rd-confirm__list">
				{ request.lines.map( ( line ) => <li key={ line }>{ line }</li> ) }
			</ul>
			{ request.word && (
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					/* translators: %s: word to type to confirm. */
					label={ sprintf( __( 'Saisissez %s pour confirmer', 'g2rd' ), request.word ) }
					value={ typed }
					onChange={ setTyped }
					autoComplete="off"
				/>
			) }
			<div className="g2rd-confirm__actions">
				<Button variant="tertiary" onClick={ onClose }>{ __( 'Annuler', 'g2rd' ) }</Button>
				<Button
					variant="primary"
					isDestructive
					disabled={ locked }
					onClick={ () => {
						onClose();
						request.run();
					} }
				>
					{ request.yes }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * Verrou d'urgence à trois niveaux.
 *
 * @param {Object}   props
 * @param {Function} props.ask    Ouvre une confirmation.
 * @param {Function} props.notify (type, message).
 */
export function EmergencyLock( { ask, notify } ) {
	const [ lock, setLock ] = useState( null );

	useEffect( () => {
		apiFetch( { url: `${ API }/mcp-lock`, headers: HEADERS } )
			.then( setLock )
			.catch( ( err ) => notify( 'error', err?.message || __( 'Impossible de lire le verrou.', 'g2rd' ) ) );
	}, [ notify ] );

	const apply = useCallback( async ( level ) => {
		try {
			const next = await apiFetch( { url: `${ API }/mcp-lock`, method: 'POST', headers: HEADERS, data: { level } } );
			setLock( next );
			/* translators: %s: lock level name. */
			notify( 'success', sprintf( __( 'Verrou : %s.', 'g2rd' ), LEVELS[ next.level ].name ) );
		} catch ( err ) {
			notify( 'error', err?.message || __( 'Le verrou n\'a pas changé.', 'g2rd' ) );
		}
	}, [ notify ] );

	if ( ! lock ) return null;

	const current = LEVELS[ lock.level ];
	const change  = ( level ) => ask( { ...LEVELS[ level ], run: () => apply( level ) } );

	return (
		<>
			{ lock.level !== 'off' && (
				<div className={ `g2rd-lock-banner g2rd-lock-banner--${ lock.level }` }>
					<span>
						{ lock.level === 'all'
							? __( 'Verrou actif : aucun agent ne peut accéder au site.', 'g2rd' )
							: __( 'Verrou actif : les écritures des agents sont gelées.', 'g2rd' ) }
					</span>
					{ lock.minimum === 'off' && (
						<Button variant="secondary" isSmall onClick={ () => change( 'off' ) }>
							{ __( 'Revenir à la normale', 'g2rd' ) }
						</Button>
					) }
				</div>
			) }
			<section className="g2rd-section">
				<div className="g2rd-section__head">
					<h3 className="g2rd-section__title">{ __( 'Verrou d\'urgence', 'g2rd' ) }</h3>
					<span className={ `g2rd-tag g2rd-tag--${ current.tone }` } role="status">{ current.name }</span>
				</div>
				<p className="g2rd-section__desc">
					{ __( 'Coupe l\'accès des agents sans supprimer les tokens. Le retour à la normale les réactive.', 'g2rd' ) }
				</p>
				<fieldset className="g2rd-lock">
					<legend className="screen-reader-text">{ __( 'Niveau du verrou', 'g2rd' ) }</legend>
					{ Object.entries( LEVELS ).map( ( [ level, def ] ) => (
						<label key={ level } className={ `g2rd-lock__level g2rd-lock__level--${ level }` }>
							<input
								type="radio"
								name="g2rd-mcp-lock"
								value={ level }
								checked={ lock.level === level }
								disabled={ RANK[ level ] < RANK[ lock.minimum ] }
								onChange={ () => change( level ) }
							/>
							<span>
								<strong>{ def.name }</strong>
								<span className="g2rd-lock__hint">{ def.hint }</span>
							</span>
						</label>
					) ) }
				</fieldset>
				{ lock.minimum !== 'off' && (
					<p className="g2rd-notice-inline">
						{ __( 'Niveau minimal imposé par G2RD_MCP_LOCK dans wp-config.php. Modifiez ce fichier pour l\'abaisser.', 'g2rd' ) }
					</p>
				) }
			</section>
		</>
	);
}

/**
 * Révocation des jetons d'un utilisateur ou de tout le site.
 *
 * @param {Object}   props
 * @param {Array}    props.owners  [{ id, name, is_current }] détenteurs d'un jeton actif.
 * @param {Function} props.ask     Ouvre une confirmation.
 * @param {Function} props.notify  (type, message).
 * @param {Function} props.onDone  Rechargement de la liste.
 */
export function BulkRevoke( { owners, ask, notify, onDone } ) {
	const [ userId, setUserId ] = useState( '' );

	const revoke = useCallback( async ( id, message ) => {
		try {
			await apiFetch( { url: `${ API }/mcp-tokens/revoke-all`, method: 'POST', headers: HEADERS, data: { user_id: id } } );
			notify( 'success', message );
			setUserId( '' );
		} catch ( err ) {
			notify( 'error', err?.message || __( 'La révocation a échoué.', 'g2rd' ) );
		}
		onDone();
	}, [ notify, onDone ] );

	const owner = owners.find( ( o ) => String( o.id ) === userId );

	const revokeUser = () => ask( {
		/* translators: %s: user display name. */
		title: sprintf( __( 'Révoquer les tokens de « %s » ?', 'g2rd' ), owner.name ),
		lines: [
			__( 'Tous ses tokens perdent l\'accès immédiatement.', 'g2rd' ),
			__( 'Cette action est définitive.', 'g2rd' ),
		],
		yes: __( 'Révoquer ses tokens', 'g2rd' ),
		/* translators: %s: user display name. */
		run: () => revoke( owner.id, sprintf( __( 'Tokens de « %s » révoqués.', 'g2rd' ), owner.name ) ),
	} );

	// user_id 0 = tous les jetons du site.
	const revokeSite = () => ask( {
		title: __( 'Révoquer tous les tokens du site ?', 'g2rd' ),
		lines: [
			__( 'Les tokens de tous les utilisateurs perdent l\'accès immédiatement.', 'g2rd' ),
			__( 'Chaque agent devra être reconfiguré avec un nouveau token.', 'g2rd' ),
			__( 'Cette action est définitive.', 'g2rd' ),
		],
		yes:  __( 'Tout révoquer', 'g2rd' ),
		word: __( 'RÉVOQUER', 'g2rd' ),
		run:  () => revoke( 0, __( 'Tous les tokens du site sont révoqués.', 'g2rd' ) ),
	} );

	return (
		<section className="g2rd-section">
			<h3 className="g2rd-section__title">{ __( 'Révocation groupée', 'g2rd' ) }</h3>
			<p className="g2rd-section__desc">
				{ __( 'Une révocation est définitive : il faudra créer de nouveaux tokens et mettre à jour chaque agent.', 'g2rd' ) }
			</p>
			<div className="g2rd-bulk">
				<div className="g2rd-bulk__zone">
					<h4>{ __( 'Tokens d\'un utilisateur', 'g2rd' ) }</h4>
					<p>{ __( 'Pour un départ ou un poste compromis. Les autres utilisateurs ne sont pas touchés.', 'g2rd' ) }</p>
					<div className="g2rd-row">
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Utilisateur', 'g2rd' ) }
							hideLabelFromVision
							value={ userId }
							onChange={ setUserId }
							options={ [
								{ value: '', label: __( 'Choisir un utilisateur', 'g2rd' ) },
								...owners.map( ( o ) => ( {
									value: String( o.id ),
									/* translators: %s: user display name. */
									label: o.is_current ? sprintf( __( '%s (vous)', 'g2rd' ), o.name ) : o.name,
								} ) ),
							] }
						/>
						<Button variant="secondary" isDestructive disabled={ ! owner } onClick={ revokeUser }>
							{ __( 'Révoquer ses tokens', 'g2rd' ) }
						</Button>
					</div>
				</div>
				<div className="g2rd-bulk__zone g2rd-bulk__zone--risk">
					<h4>{ __( 'Tous les tokens du site', 'g2rd' ) }</h4>
					<p>{ __( 'Pour une fuite ou un doute sérieux. Tous les agents perdent l\'accès immédiatement.', 'g2rd' ) }</p>
					<Button variant="primary" isDestructive onClick={ revokeSite }>
						{ __( 'Tout révoquer…', 'g2rd' ) }
					</Button>
				</div>
			</div>
		</section>
	);
}
