import { useState } from '@wordpress/element';
import { Button, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

// Les identifiants « extension.ressource.action » viennent de l'API (McpAuthorization::known()).
const GROUPS = {
	wordpress:   'WordPress',
	woocommerce: 'WooCommerce',
	fluentcart:  'FluentCart',
	fluentforms: 'Fluent Forms',
	fluentcommunity: 'FluentCommunity',
	fluentcrm: 'FluentCRM',
	fluentsupport: 'FluentSupport',
	fluentbooking: 'FluentBooking',
	fluentsmtp: 'FluentSMTP',
	acf: 'Advanced Custom Fields',
	multilingual: 'Polylang / WPML',
	events: 'The Events Calendar',
	scheduler: 'Action Scheduler',
};

const RESOURCES = {
	posts:    __( 'Articles et pages', 'g2rd' ),
	media:    __( 'Médias', 'g2rd' ),
	terms:    __( 'Catégories et étiquettes', 'g2rd' ),
	seo:      __( 'SEO et redirections', 'g2rd' ),
	menus:    __( 'Menus', 'g2rd' ),
	design:   __( 'Éditeur de site', 'g2rd' ),
	history:  __( 'Révisions et corbeille', 'g2rd' ),
	comments: __( 'Commentaires', 'g2rd' ),
	plugins:  __( 'Extensions', 'g2rd' ),
	options:  __( 'Réglages', 'g2rd' ),
	users:    __( 'Utilisateurs', 'g2rd' ),
	roles:    __( 'Rôles', 'g2rd' ),
	cron:     __( 'Événements planifiés (WP-Cron)', 'g2rd' ),
	diagnostics: __( 'Diagnostics', 'g2rd' ),
	system: __( 'Système et sécurité', 'g2rd' ),
	taxonomies: __( 'Toutes les taxonomies', 'g2rd' ),
	menuitems: __( 'Création et éléments de menus', 'g2rd' ),
	formdesign: __( 'Conception de formulaires', 'g2rd' ),
	site:     __( 'Site', 'g2rd' ),
	batch:    __( 'Lots d’opérations', 'g2rd' ),
	jobs: __( 'Tâches en arrière-plan', 'g2rd' ),
	fields: __( 'Champs personnalisés (ACF)', 'g2rd' ),
	translations: __( 'Traductions', 'g2rd' ),
	events: __( 'Événements', 'g2rd' ),
	actions: __( 'Actions planifiées', 'g2rd' ),
	products: __( 'Produits', 'g2rd' ),
	orders:   __( 'Commandes', 'g2rd' ),
	refunds:  __( 'Remboursements', 'g2rd' ),
	coupons:  __( 'Coupons', 'g2rd' ),
	settings: __( 'Taxes et livraison', 'g2rd' ),
	reports:  __( 'Ventes', 'g2rd' ),
	subscriptions: __( 'Abonnements', 'g2rd' ),
	notifications: __( 'Notifications e-mail', 'g2rd' ),
	stats:    __( 'Statistiques', 'g2rd' ),
	forms:    __( 'Formulaires', 'g2rd' ),
	spaces:   __( 'Espaces', 'g2rd' ),
	publications: __( 'Publications', 'g2rd' ),
	members:  __( 'Membres', 'g2rd' ),
	courses:  __( 'Cours', 'g2rd' ),
	contacts: __( 'Contacts', 'g2rd' ),
	marketing: __( 'Listes et campagnes', 'g2rd' ),
	notes:    __( 'Notes internes', 'g2rd' ),
	tickets:  __( 'Tickets', 'g2rd' ),
	bookings: __( 'Réservations', 'g2rd' ),
	delivery: __( 'État des envois', 'g2rd' ),
	entries:  __( 'Entrées', 'g2rd' ),
};

// L'ordre des clés fixe celui des cases.
const ACTIONS = {
	read:    __( 'lire', 'g2rd' ),
	write:   __( 'écrire', 'g2rd' ),
	manage:  __( 'gérer', 'g2rd' ),
	delete:  __( 'supprimer', 'g2rd' ),
	status:  __( 'changer le statut', 'g2rd' ),
	export:  __( 'exporter en clair', 'g2rd' ),
	execute: __( 'exécuter', 'g2rd' ),
};

export const isReadPermission = ( permission ) => permission.endsWith( '.read' ) || permission.endsWith( '.export' );

/**
 * Coche ou décoche un droit en gardant la ligne cohérente : écrire implique lire.
 * « wordpress.batch » n'a pas de ressource : il n'entraîne rien.
 */
export function togglePermission( selected, id, checked, available ) {
	const parts  = id.split( '.' );
	const prefix = parts.length === 3 ? `${ parts[ 0 ] }.${ parts[ 1 ] }.` : null;
	const read   = prefix && `${ prefix }read`;

	if ( checked ) {
		const implied = ! isReadPermission( id ) && available.includes( read ) && ! selected.includes( read );
		return [ ...selected, id, ...( implied ? [ read ] : [] ) ];
	}

	return selected.filter( ( p ) => p !== id && ! ( id === read && p.startsWith( prefix ) && ! isReadPermission( p ) ) );
}

/** Range les permissions par extension puis par ressource, dans l'ordre d'affichage. */
export function groupPermissions( available ) {
	return Object.keys( GROUPS ).map( ( group ) => {
		const mine = available.filter( ( p ) => p.startsWith( `${ group }.` ) );
		const rows = Object.keys( RESOURCES ).map( ( resource ) => ( {
			resource,
			items: Object.keys( ACTIONS )
				// « wordpress.batch » n'a pas d'action : il s'affiche sous « exécuter ».
				.map( ( action ) => ( {
					action,
					id: action === 'execute' ? `${ group }.${ resource }` : `${ group }.${ resource }.${ action }`,
				} ) )
				.filter( ( { id } ) => mine.includes( id ) ),
		} ) ).filter( ( row ) => row.items.length );
		return { group, rows };
	} ).filter( ( { rows } ) => rows.length );
}

export function TokenPermissions( { available, custom, onCustom, selected, onSelected, readOnly, editing = false } ) {
	const [ note, setNote ] = useState( '' );
	const mode = ( value, title, hint ) => (
		<label className="g2rd-lock__level">
			<input
				type="radio"
				name="g2rd-token-mode"
				checked={ custom === value }
				onChange={ () => onCustom( value ) }
			/>
			<span>
				<strong>{ title }</strong>
				<span className="g2rd-lock__hint">{ hint }</span>
			</span>
		</label>
	);

	const toggle = ( id, checked ) => {
		const next = togglePermission( selected, id, checked, available );
		if ( checked && next.length > selected.length + 1 ) {
			setNote( __( '« lire » a été coché avec ce droit.', 'g2rd' ) );
		} else if ( ! checked && next.length < selected.length - 1 ) {
			setNote( __( 'Sans « lire », les droits d’écriture de la même ligne sont aussi décochés.', 'g2rd' ) );
		} else {
			setNote( '' );
		}
		onSelected( next );
	};

	return (
		<div className="g2rd-perms">
			{ ! editing && (
				<fieldset className="g2rd-lock">
					<legend className="g2rd-perms__legend">{ __( 'Droits', 'g2rd' ) }</legend>
					{ mode( false, __( 'Standard', 'g2rd' ), __( 'Comme les tokens actuels. N’inclut pas les écritures dans les extensions ajoutées depuis.', 'g2rd' ) ) }
					{ mode( true, __( 'Personnalisé', 'g2rd' ), __( 'Uniquement les droits cochés ci-dessous.', 'g2rd' ) ) }
				</fieldset>
			) }

			{ custom && (
				<>
					{ groupPermissions( available ).map( ( { group, rows } ) => {
						const count = selected.filter( ( p ) => p.startsWith( `${ group }.` ) ).length;
						return (
							<details key={ group } className="g2rd-perms__group" open={ group !== 'wordpress' }>
								<summary>
									<strong>{ GROUPS[ group ] }</strong>
									{ count > 0 && (
										// translators: %d : nombre de droits cochés dans le groupe.
										<span className="g2rd-muted g2rd-muted--sm">{ sprintf( __( '%d droit(s)', 'g2rd' ), count ) }</span>
									) }
								</summary>
								{ rows.map( ( { resource, items } ) => (
									<div key={ resource } className="g2rd-perms__row" role="group" aria-label={ RESOURCES[ resource ] }>
										<span>{ RESOURCES[ resource ] }</span>
										<div>
											{ items.map( ( { action, id } ) => (
												<label key={ id }>
													<input
														type="checkbox"
														value={ id }
														checked={ selected.includes( id ) }
														disabled={ readOnly && ! isReadPermission( id ) }
														onChange={ ( e ) => toggle( id, e.target.checked ) }
													/>
													{ ACTIONS[ action ] }
												</label>
											) ) }
										</div>
									</div>
								) ) }
							</details>
						);
					} ) }
					<p className="g2rd-muted g2rd-muted--sm" role="status">{ note }</p>
					<p className="g2rd-muted g2rd-muted--sm">
						{ __( 'La portée « Lecture seule » grise les droits d’écriture. Les réglages du thème, les droits WordPress du compte, la confirmation par e-mail et le verrou s’appliquent toujours en plus.', 'g2rd' ) }
					</p>
				</>
			) }
		</div>
	);
}

/**
 * Droits d'un token actif : la clé ne change pas. Un token « Standard » est prérempli avec ses
 * droits actuels et devient « Personnalisé » à l'enregistrement.
 */
export function TokenRightsEditor( { token, available, standard, ask, onSave, onCancel } ) {
	// En lecture seule, seules les cases d'écriture affichées tombent : les droits d'outils tiers,
	// sans case à l'écran, sont conservés.
	const survivesReadOnly = ( p ) => isReadPermission( p ) || ! available.includes( p );
	const stored           = token.permissions ?? standard;
	const current          = token.scope === 'read_only' ? stored.filter( survivesReadOnly ) : stored;

	const [ scope,    setScope    ] = useState( token.scope === 'editor' ? 'editor' : 'read_only' );
	const [ selected, setSelected ] = useState( current );
	const [ saving,   setSaving   ] = useState( false );

	const added   = selected.filter( ( p ) => ! current.includes( p ) );
	const removed = current.filter( ( p ) => ! selected.includes( p ) ).length;
	const upgrade = scope === 'editor' && token.scope !== 'editor';
	// Sans changement, rien à enregistrer : un token « Standard » n'est pas converti pour rien.
	const changed = added.length > 0 || removed > 0 || scope !== ( token.scope === 'editor' ? 'editor' : 'read_only' );

	const changeScope = ( next ) => {
		setScope( next );
		if ( next === 'read_only' ) setSelected( ( prev ) => prev.filter( survivesReadOnly ) );
	};

	const save = async () => {
		setSaving( true );
		await onSave( { scope, permissions: selected } );
		setSaving( false );
	};

	const label = ( id ) => {
		const [ group, resource, action = 'execute' ] = id.split( '.' );
		return `${ GROUPS[ group ] || group } — ${ RESOURCES[ resource ] || resource } : ${ ACTIONS[ action ] || action }`;
	};

	const submit = () => {
		if ( ! added.length && ! upgrade ) {
			save();
			return;
		}
		ask( {
			title: __( 'Ajouter des droits à ce token ?', 'g2rd' ),
			lines: [
				...( upgrade ? [ __( '+ Portée Éditeur', 'g2rd' ) ] : [] ),
				...added.map( ( id ) => `+ ${ label( id ) }` ),
				__( 'Toute personne qui détient la clé obtient ces droits.', 'g2rd' ),
			],
			yes: __( 'Ajouter les droits', 'g2rd' ),
			run: save,
		} );
	};

	return (
		<div className="g2rd-panel g2rd-panel--inline g2rd-rights">
			<p className="g2rd-panel__lead">
				<strong>{ __( 'La clé ne change pas.', 'g2rd' ) }</strong>
				{ ' ' }{ __( 'Le client MCP déjà configuré garde son accès, avec les nouveaux droits dès l’enregistrement.', 'g2rd' ) }
			</p>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				className="g2rd-perms__scope"
				label={ __( 'Portée', 'g2rd' ) }
				value={ scope }
				options={ [
					{ label: __( 'Lecture seule', 'g2rd' ), value: 'read_only' },
					{ label: __( 'Éditeur', 'g2rd' ), value: 'editor' },
				] }
				onChange={ changeScope }
			/>
			<TokenPermissions editing custom available={ available } selected={ selected } onSelected={ setSelected } readOnly={ scope === 'read_only' } />
			{ ! token.permissions && (
				<p className="g2rd-muted g2rd-muted--sm">
					{ __( 'Token « Standard » : l’enregistrement le rend « Personnalisé », sans retour possible. Ses droits « articles » se limitent alors aux contenus publics.', 'g2rd' ) }
				</p>
			) }
			<div className="g2rd-perms__actions">
				<span className="g2rd-muted g2rd-muted--sm" role="status">
					{ selected.length
						// translators: 1: droits cochés, 2: ajouts, 3: retraits.
						? sprintf( __( '%1$d droit(s) — %2$d ajout(s), %3$d retrait(s)', 'g2rd' ), selected.length, added.length, removed )
						: __( 'Cochez au moins un droit', 'g2rd' ) }
				</span>
				<Button variant="tertiary" onClick={ onCancel }>{ __( 'Annuler', 'g2rd' ) }</Button>
				<Button variant="primary" onClick={ submit } disabled={ saving || ! changed || ! selected.length }>
					{ __( 'Enregistrer les droits', 'g2rd' ) }
				</Button>
			</div>
		</div>
	);
}
