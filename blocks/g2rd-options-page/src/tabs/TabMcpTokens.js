import { useState, useEffect, useCallback, useRef, Fragment } from '@wordpress/element';
import { Button, Spinner, TextControl, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { BulkRevoke, ConfirmModal, EmergencyLock } from '../components/McpSecurity';
import { TokenPermissions, TokenRightsEditor, isReadPermission } from '../components/TokenPermissions';

const { restBase, nonce } = window.G2RDOptionsData || {};
const API          = `${ restBase }g2rd/v1`;
const MCP_ENDPOINT = `${ restBase }g2rd/v1/mcp`;

function formatDate( iso ) {
	if ( ! iso ) return '—';
	return new Date( iso ).toLocaleString( 'fr-FR', {
		day: '2-digit', month: '2-digit', year: 'numeric',
		hour: '2-digit', minute: '2-digit',
	} );
}

/**
 * Dérive une clé de serveur MCP propre au site depuis l'URL de l'API REST.
 *
 * Sans cela tous les sites partagent la clé « g2rd » : coller le snippet d'un
 * second site écrase silencieusement la configuration du premier, et les deux
 * ne peuvent pas coexister dans le même fichier de configuration.
 *
 * L'extension de domaine est retirée pour la lisibilité — deux sites homonymes
 * sur des extensions différentes produiraient donc la même clé.
 *
 * @param {string} base URL de base de l'API REST (ex. https://exemple.fr/wp-json/).
 * @return {string} Clé du type « g2rd-exemple », ou « g2rd » si le domaine est inexploitable.
 */
function buildServerKey( base ) {
	let url;

	try {
		url = new URL( base );
	} catch ( e ) {
		return 'g2rd';
	}

	const host   = url.hostname.toLowerCase().replace( /^www\./, '' );
	const labels = host.split( '.' );

	// Retire l'extension, sauf pour une IP (dernier segment numérique) ou un
	// hostname sans point comme « localhost ».
	if ( labels.length > 1 && ! /^\d+$/.test( labels[ labels.length - 1 ] ) ) {
		labels.pop();
	}

	/*
	 * Le chemin fait partie de l'identité du site : sur un multisite en
	 * sous-répertoire, deux sites distincts partagent l'hôte et ne se
	 * distinguent que par lui. S'en tenir au hostname leur donnerait la même
	 * clé, donc la collision que cette dérivation doit justement éviter.
	 */
	const segments = url.pathname.split( '/' ).filter( Boolean );

	// « wp-json » est commun à tous les sites et n'apporte aucune distinction.
	if ( segments.length && /^wp-json$/i.test( segments[ segments.length - 1 ] ) ) {
		segments.pop();
	}

	// Les domaines accentués arrivent déjà en punycode via URL().
	const slug = labels
		.concat( segments )
		.join( '-' )
		.toLowerCase()
		.replace( /[^a-z0-9-]+/g, '-' )
		.replace( /-{2,}/g, '-' )
		.replace( /^-+|-+$/g, '' );

	return slug ? `g2rd-${ slug }` : 'g2rd';
}

const SERVER_KEY = buildServerKey( restBase );

// Config stdio via le bridge npm-linked (g2rd-mcp-bridge doit être installé : npm link depuis le thème).
function buildClaudeDesktopConfig( token ) {
	return JSON.stringify( {
		mcpServers: {
			[ SERVER_KEY ]: {
				command: 'g2rd-mcp-bridge',
				env:     {
					G2RD_MCP_URL:   MCP_ENDPOINT,
					G2RD_MCP_TOKEN: token,
				},
			},
		},
	}, null, 2 );
}

// Config HTTP directe pour Claude Code CLI et clients MCP supportant Streamable HTTP.
function buildClaudeCodeConfig( token ) {
	return JSON.stringify( {
		mcpServers: {
			[ SERVER_KEY ]: {
				type:    'http',
				url:     MCP_ENDPOINT,
				headers: {
					Authorization: `Bearer ${ token }`,
				},
			},
		},
	}, null, 2 );
}

function IntegrationCode( { token } ) {
	const [ copiedKey, setCopiedKey ] = useState( null );

	const copy = useCallback( ( text, key ) => {
		navigator.clipboard.writeText( text );
		setCopiedKey( key );
		setTimeout( () => setCopiedKey( null ), 2000 );
	}, [] );

	const desktopConfig = buildClaudeDesktopConfig( token );
	const codeConfig    = buildClaudeCodeConfig( token );

	const block = ( label, hint, code, key ) => (
		<div className="g2rd-snippet">
			<div className="g2rd-snippet__head">
				<strong className="g2rd-snippet__label">{ label }</strong>
				<span className="g2rd-muted g2rd-muted--sm">{ hint }</span>
			</div>
			<div className="g2rd-code-wrap">
				<pre className="g2rd-code">{ code }</pre>
				<Button
					isSmall
					className={ `g2rd-code__copy${ copiedKey === key ? ' is-copied' : '' }` }
					onClick={ () => copy( code, key ) }
				>
					{ copiedKey === key ? '✓ Copié' : 'Copier' }
				</Button>
			</div>
		</div>
	);

	return (
		<div className="g2rd-card g2rd-integration">
			<h4 className="g2rd-integration__title">
				<span className="dashicons dashicons-editor-code g2rd-ico g2rd-ico--lead"></span>
				Code d'intégration
			</h4>
			<p className="g2rd-muted g2rd-integration__lead">
				Endpoint MCP : <code>{ MCP_ENDPOINT }</code>
				<br />
				Clé du serveur : <code>{ SERVER_KEY }</code> — dérivée du domaine, pour que plusieurs sites G2RD coexistent dans la même configuration.
			</p>
			<p className="g2rd-muted g2rd-integration__note">
				À fusionner dans l'objet <code>mcpServers</code> de votre fichier de configuration : ne remplacez pas le fichier entier, vos autres serveurs MCP seraient perdus.
			</p>

			{ block(
				'Claude Desktop',
				'~/Library/Application Support/Claude/claude_desktop_config.json (macOS)',
				desktopConfig,
				'desktop'
			) }
			{ block(
				'Claude Code (.mcp.json)',
				'Dossier racine du projet ou ~/.claude/.mcp.json',
				codeConfig,
				'code'
			) }
		</div>
	);
}

function TokenStatusBadge( { status } ) {
	const tones  = { active: 'success', expired: 'warning', revoked: 'danger', other_site: 'warning', other_env: 'warning', outdated: 'warning' };
	const labels = {
		active:     __( 'Actif', 'g2rd' ),
		expired:    __( 'Expiré', 'g2rd' ),
		revoked:    __( 'Révoqué', 'g2rd' ),
		other_site: __( 'Refusé : autre site', 'g2rd' ),
		other_env:  __( 'Refusé : autre environnement', 'g2rd' ),
		outdated:   __( 'Refusé : périmé', 'g2rd' ),
	};
	return (
		<span className={ `g2rd-tag g2rd-tag--xs g2rd-tag--${ tones[ status ] || 'danger' }` }>
			{ labels[ status ] || status }
		</span>
	);
}

export function TabMcpTokens() {
	const [ tokens,      setTokens      ] = useState( [] );
	const [ isLoading,   setIsLoading   ] = useState( true );
	const [ isCreating,  setIsCreating  ] = useState( false );
	const [ newToken,    setNewToken    ] = useState( null );
	const [ notice,      setNotice      ] = useState( null );
	const [ name,        setName        ] = useState( '' );
	const [ scope,       setScope       ] = useState( 'read_only' );
	const [ expiresIn,   setExpiresIn   ] = useState( 30 );
	const [ expandedId,  setExpandedId  ] = useState( null );
	const [ showInactive, setShowInactive ] = useState( false );
	const [ owners,  setOwners  ] = useState( [] );
	const [ confirm, setConfirm ] = useState( null );
	const [ available,   setAvailable   ] = useState( [] );
	const [ custom,      setCustom      ] = useState( false );
	const [ permissions, setPermissions ] = useState( [] );
	const [ standard,    setStandard    ] = useState( [] );
	const [ editingId,   setEditingId   ] = useState( null );
	const missingRight = custom && permissions.length === 0;

	// En lecture seule, les droits d'écriture sont décochés, pas seulement grisés.
	const handleScope = useCallback( ( next ) => {
		setScope( next );
		if ( next === 'read_only' ) setPermissions( ( prev ) => prev.filter( isReadPermission ) );
	}, [] );

	// Le bouton « Créer » est sous le formulaire : sans défilement, le token (affiché une seule
	// fois) et les erreurs apparaissent hors de l'écran.
	const revealRef = useRef( null );
	const noticeRef = useRef( null );

	useEffect( () => {
		revealRef.current?.focus( { preventScroll: true } );
		revealRef.current?.scrollIntoView( { block: 'start' } );
	}, [ newToken ] );

	useEffect( () => {
		if ( notice?.type === 'error' ) noticeRef.current?.scrollIntoView( { block: 'center' } );
	}, [ notice ] );

	const showNotice = useCallback( ( type, message ) => {
		setNotice( { type, message } );
		setTimeout( () => setNotice( null ), 8000 );
	}, [] );

	const loadTokens = useCallback( async ( withInactive ) => {
		setIsLoading( true );
		try {
			const url = addQueryArgs( `${ API }/mcp-tokens`, withInactive ? { include_inactive: 1 } : {} );
			const res = await apiFetch( {
				url,
				headers: { 'X-WP-Nonce': nonce },
			} );
			setTokens( res?.tokens || [] );
			setOwners( res?.owners || [] );
			setAvailable( res?.available_permissions || [] );
			setStandard( res?.standard_permissions || [] );
		} catch ( err ) {
			showNotice( 'error', err?.message || 'Erreur lors du chargement des tokens.' );
		} finally {
			setIsLoading( false );
		}
	}, [ showNotice ] );

	const toggleInactive = useCallback( () => {
		const next = ! showInactive;
		setShowInactive( next );
		loadTokens( next );
	}, [ showInactive, loadTokens ] );

	useEffect( () => { loadTokens( false ); }, [ loadTokens ] );

	const handleCreate = useCallback( async () => {
		if ( ! name.trim() ) {
			showNotice( 'error', 'Le nom du token est obligatoire.' );
			return;
		}
		setIsCreating( true );
		setNewToken( null );
		try {
			const res = await apiFetch( {
				url: `${ API }/mcp-tokens`,
				method: 'POST',
				headers: { 'X-WP-Nonce': nonce },
				// Sans « permissions », le token reçoit la liste d'outils standard.
				data: { name: name.trim(), scope, expires_in_days: expiresIn, ...( custom && { permissions } ) },
			} );
			setNewToken( res );
			setName( '' );
			setScope( 'read_only' );
			setExpiresIn( 30 );
			setCustom( false );
			setPermissions( [] );
			await loadTokens( showInactive );
		} catch ( err ) {
			showNotice( 'error', err?.message || 'Erreur lors de la création.' );
		} finally {
			setIsCreating( false );
		}
	}, [ name, scope, expiresIn, custom, permissions, showInactive, loadTokens, showNotice ] );

	const saveRights = useCallback( async ( id, data ) => {
		try {
			await apiFetch( {
				url: `${ API }/mcp-tokens/${ id }/permissions`,
				method: 'POST',
				headers: { 'X-WP-Nonce': nonce },
				data,
			} );
			setEditingId( null );
			showNotice( 'success', __( 'Droits enregistrés. La clé est inchangée.', 'g2rd' ) );
			await loadTokens( showInactive );
		} catch ( err ) {
			showNotice( 'error', err?.message || __( 'Droits non modifiés.', 'g2rd' ) );
		}
	}, [ showNotice, showInactive, loadTokens ] );

	const revokeOne = useCallback( async ( id ) => {
		// Suppression optimiste immédiate.
		setTokens( ( prev ) => prev.filter( ( t ) => t.id !== id ) );
		if ( expandedId === id ) setExpandedId( null );
		try {
			await apiFetch( {
				url: `${ API }/mcp-tokens/${ id }`,
				method: 'DELETE',
				headers: { 'X-WP-Nonce': nonce },
			} );
			showNotice( 'success', __( 'Token révoqué.', 'g2rd' ) );
			loadTokens( showInactive );
		} catch ( err ) {
			showNotice( 'error', err?.message || __( 'Erreur lors de la révocation.', 'g2rd' ) );
			loadTokens( showInactive );
		}
	}, [ showNotice, expandedId, showInactive, loadTokens ] );

	const handleRevoke = useCallback( ( id, tokenName ) => setConfirm( {
		title: __( 'Révoquer ce token ?', 'g2rd' ),
		lines: [ sprintf( __( '« %s » perd l\'accès immédiatement.', 'g2rd' ), tokenName ) ],
		yes:   __( 'Révoquer', 'g2rd' ),
		run:   () => revokeOne( id ),
	} ), [ revokeOne ] );

	const reload = useCallback( () => {
		setExpandedId( null );
		setNewToken( null ); // Le token affiché peut faire partie des révoqués.
		loadTokens( showInactive );
	}, [ showInactive, loadTokens ] );

	const handlePurge = useCallback( async ( id, tokenName ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( `Supprimer définitivement le token « ${ tokenName } » ?\nCette action est irréversible.` ) ) return;
		try {
			await apiFetch( {
				url: `${ API }/mcp-tokens/${ id }/purge`,
				method: 'DELETE',
				headers: { 'X-WP-Nonce': nonce },
			} );
			showNotice( 'success', 'Token supprimé.' );
			setTokens( ( prev ) => prev.filter( ( t ) => t.id !== id ) );
			if ( expandedId === id ) setExpandedId( null );
		} catch ( err ) {
			showNotice( 'error', err?.message || 'Erreur lors de la suppression.' );
		}
	}, [ showNotice, expandedId ] );

	const copyToken = useCallback( ( token ) => {
		navigator.clipboard.writeText( token );
		showNotice( 'success', 'Token copié dans le presse-papier.' );
	}, [ showNotice ] );

	return (
		<div className="g2rd-tab-content">
			<EmergencyLock ask={ setConfirm } notify={ showNotice } />
			<section className="g2rd-section">
				<div className="g2rd-section__head">
					<h3 className="g2rd-section__title">
						<span className="dashicons dashicons-shield"></span>
						Tokens API MCP
					</h3>
					<div className="g2rd-row">
						<Button variant="secondary" isSmall onClick={ toggleInactive }>
							<span className={ `dashicons dashicons-${ showInactive ? 'hidden' : 'visibility' } g2rd-ico` }></span>
							{ showInactive ? 'Masquer inactifs' : 'Afficher inactifs' }
						</Button>
						<Button variant="secondary" isSmall onClick={ () => loadTokens( showInactive ) } disabled={ isLoading }>
							<span className="dashicons dashicons-update g2rd-ico"></span>
							Rafraîchir
						</Button>
					</div>
				</div>
				<p className="g2rd-section__desc">
					Créez des tokens d'accès pour les agents MCP. Le token en clair n'est affiché qu'une seule fois à la création.
				</p>

				{ notice && (
					<div ref={ noticeRef } role="alert" className={ `notice notice-${ notice.type } is-dismissible g2rd-notice-inline` }>
						<p>{ notice.message }</p>
					</div>
				) }

				{ newToken && (
					<div ref={ revealRef } tabIndex={ -1 } className="g2rd-reveal">
						<strong className="g2rd-reveal__title">
							<span className="dashicons dashicons-yes-alt g2rd-ico g2rd-ico--lead"></span>
							Token créé — copiez-le maintenant, il ne sera plus affiché.
						</strong>
						<div className="g2rd-row g2rd-reveal__row">
							<code className="g2rd-reveal__value">
								{ newToken.token }
							</code>
							<Button variant="secondary" isSmall onClick={ () => copyToken( newToken.token ) }>
								<span className="dashicons dashicons-clipboard g2rd-ico g2rd-ico--bare"></span>
							</Button>
						</div>
						<p className="g2rd-reveal__meta">
							Portée : <strong>{ newToken.scope }</strong> — Expire le : <strong>{ formatDate( newToken.expires_at ) }</strong>
						</p>
						<IntegrationCode token={ newToken.token } />
					</div>
				) }

				{ /* ── Formulaire de création ── */ }
				<div className="g2rd-panel">
					<h3 className="g2rd-panel__title">Créer un nouveau token</h3>
					<div className="g2rd-form-grid g2rd-form-grid--tokens">
						<div>
							<TextControl
								label="Nom du token"
								value={ name }
								onChange={ setName }
								placeholder="Ex : Claude Desktop prod"
							/>
						</div>
						<div>
							<SelectControl __next40pxDefaultSize __nextHasNoMarginBottom
								label="Portée"
								value={ scope }
								options={ [
									{ label: 'Lecture seule', value: 'read_only' },
									{ label: 'Éditeur', value: 'editor' },
								] }
								onChange={ handleScope }
							/>
						</div>
						<div>
							<TextControl
								label="Durée (jours)"
								type="number"
								min={ 1 }
								max={ 365 }
								value={ expiresIn }
								onChange={ ( v ) => setExpiresIn( Math.min( 365, Math.max( 1, parseInt( v, 10 ) || 30 ) ) ) }
							/>
						</div>
					</div>
					<TokenPermissions
						available={ available }
						custom={ custom }
						onCustom={ setCustom }
						selected={ permissions }
						onSelected={ setPermissions }
						readOnly={ scope === 'read_only' }
					/>
					<div className="g2rd-perms__actions">
						<span className="g2rd-muted g2rd-muted--sm" role="status">
							{ custom && ( missingRight
								? __( 'Cochez au moins un droit', 'g2rd' )
								// translators: %d : nombre total de droits cochés.
								: sprintf( __( '%d droit(s) choisi(s)', 'g2rd' ), permissions.length ) ) }
						</span>
						<Button variant="primary" onClick={ handleCreate } disabled={ isCreating || missingRight }>
							{ isCreating ? <Spinner /> : (
								<>
									<span className="dashicons dashicons-plus-alt g2rd-ico g2rd-ico--btn"></span>
									{ ' ' }{ __( 'Créer le token', 'g2rd' ) }
								</>
							) }
						</Button>
					</div>
				</div>

				{ /* ── Tableau des tokens ── */ }
				{ isLoading ? (
					<div className="g2rd-loading"><Spinner /></div>
				) : tokens.length === 0 ? (
					<p className="g2rd-muted g2rd-muted--italic">
						{ showInactive ? 'Aucun token.' : 'Aucun token actif.' }
					</p>
				) : (
					<div className="g2rd-table-scroll">
					<table className="widefat striped g2rd-table g2rd-table--compact">
						<thead>
							<tr>
								<th>Nom</th>
								<th>Statut</th>
								<th>Portée</th>
								<th>Préfixe</th>
								<th>Expire le</th>
								<th>Intégration</th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							{ tokens.map( ( t ) => {
								const isInactive = t.status !== 'active';
								// Seuls les jetons révoqués ou expirés se suppriment ; un jeton refusé ici se révoque.
								const isPurgeable = t.status === 'revoked' || t.status === 'expired';
								const tokenName  = t.token_name || t.name;
								return (
									<Fragment key={ t.id }>
										<tr className={ isInactive ? 'is-inactive' : undefined }>
											<td><strong>{ tokenName }</strong></td>
											<td><TokenStatusBadge status={ t.status } /></td>
											<td>
												<span className={ `g2rd-tag g2rd-tag--${ t.scope === 'editor' ? 'warning' : 'info' }` }>
													{ t.scope === 'editor' ? 'Éditeur' : 'Lecture seule' }
												</span>
											</td>
											<td><code className="g2rd-code-inline">{ t.token_prefix }…</code></td>
											<td className={ isInactive ? 'is-expired' : 'is-compact' }>
												{ formatDate( t.expires_at ) }
											</td>
											<td>
												{ ! isInactive && (
													<Button
														variant="link"
														isSmall
														className="g2rd-link-plain"
														onClick={ () => { setEditingId( null ); setExpandedId( expandedId === t.id ? null : t.id ); } }
													>
														<span className={ `dashicons dashicons-${ expandedId === t.id ? 'arrow-up-alt2' : 'editor-code' } g2rd-ico g2rd-ico--sm` }></span>
														{ expandedId === t.id ? 'Fermer' : 'Voir config' }
													</Button>
												) }
											</td>
											<td>
												{ isPurgeable ? (
													<Button variant="secondary" isDestructive isSmall onClick={ () => handlePurge( t.id, tokenName ) }>
														<span className="dashicons dashicons-trash g2rd-ico g2rd-ico--sm"></span>
														Supprimer
													</Button>
												) : (
													<div className="g2rd-row g2rd-row--actions">
														{ ! isInactive && (
															<Button
																variant="secondary"
																isSmall
																aria-expanded={ editingId === t.id }
																onClick={ () => { setExpandedId( null ); setEditingId( editingId === t.id ? null : t.id ); } }
															>
																{ __( 'Modifier les droits', 'g2rd' ) }
															</Button>
														) }
														<Button variant="secondary" isDestructive isSmall onClick={ () => handleRevoke( t.id, tokenName ) }>
															{ __( 'Révoquer', 'g2rd' ) }
														</Button>
													</div>
												) }
											</td>
										</tr>
										{ editingId === t.id && ! isInactive && (
											<tr>
												<td colSpan={ 7 } className="g2rd-table__config">
													<TokenRightsEditor
														token={ t }
														available={ available }
														standard={ standard }
														ask={ setConfirm }
														onSave={ ( data ) => saveRights( t.id, data ) }
														onCancel={ () => setEditingId( null ) }
													/>
												</td>
											</tr>
										) }
										{ expandedId === t.id && ! isInactive && (
											<tr key={ `${ t.id }-config` }>
												<td colSpan={ 7 } className="g2rd-table__config">
													<div className="g2rd-panel g2rd-panel--inline">
														<p className="g2rd-muted g2rd-panel__lead">
															Endpoint MCP : <code>{ MCP_ENDPOINT }</code>
															<br />
															<em>Le token complet n'est plus disponible. Utilisez les configs ci-dessous avec le préfixe affiché si vous avez conservé le token.</em>
														</p>
														<p className="g2rd-muted g2rd-panel__lead">
															À fusionner dans l'objet <code>mcpServers</code> de votre fichier de configuration : ne remplacez pas le fichier entier, vos autres serveurs MCP seraient perdus.
														</p>
														<p className="g2rd-snippet__caption">Claude Desktop <span className="g2rd-muted">(remplacer VOTRE_TOKEN par votre valeur)</span></p>
														<pre className="g2rd-code g2rd-code--spaced">{ buildClaudeDesktopConfig( `${ t.token_prefix }…VOTRE_TOKEN` ) }</pre>
														<p className="g2rd-snippet__caption">Claude Code <span className="g2rd-muted">(remplacer VOTRE_TOKEN par votre valeur)</span></p>
														<pre className="g2rd-code">{ buildClaudeCodeConfig( `${ t.token_prefix }…VOTRE_TOKEN` ) }</pre>
													</div>
												</td>
											</tr>
										) }
								</Fragment>
							);
						} ) }
						</tbody>
					</table>
					</div>
				) }
			</section>
			<BulkRevoke owners={ owners } ask={ setConfirm } notify={ showNotice } onDone={ reload } />
			{ confirm && <ConfirmModal request={ confirm } onClose={ () => setConfirm( null ) } /> }
		</div>
	);
}
