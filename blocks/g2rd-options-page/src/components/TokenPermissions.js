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

export function TokenPermissions( { available, custom, onCustom, selected, onSelected, readOnly } ) {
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

	const toggle = ( id, checked ) => onSelected(
		checked ? [ ...selected, id ] : selected.filter( ( p ) => p !== id )
	);

	return (
		<div className="g2rd-perms">
			<fieldset className="g2rd-lock">
				<legend className="g2rd-perms__legend">{ __( 'Droits', 'g2rd' ) }</legend>
				{ mode( false, __( 'Standard', 'g2rd' ), __( 'Comme les tokens actuels. N’inclut pas les écritures dans les extensions ajoutées depuis.', 'g2rd' ) ) }
				{ mode( true, __( 'Personnalisé', 'g2rd' ), __( 'Uniquement les droits cochés ci-dessous.', 'g2rd' ) ) }
			</fieldset>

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
					<p className="g2rd-muted g2rd-muted--sm">
						{ __( 'La portée « Lecture seule » grise les droits d’écriture. Les réglages du thème, les droits WordPress du compte, la confirmation par e-mail et le verrou s’appliquent toujours en plus.', 'g2rd' ) }
					</p>
				</>
			) }
		</div>
	);
}
