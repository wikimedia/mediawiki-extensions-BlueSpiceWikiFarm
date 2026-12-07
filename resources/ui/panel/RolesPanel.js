ext.bluespiceWikiFarm.ui.RolesPanel = function ( cfg ) {
	cfg = cfg || {};
	this.wikiFarmIsRoot = cfg.wikiFarmIsRoot || false;

	ext.bluespiceWikiFarm.ui.RolesPanel.parent.call( this, {
		padded: true,
		expanded: false
	} );

	this.$element.addClass( 'bs-access-management-roles' );
	this.build();
};

OO.inheritClass( ext.bluespiceWikiFarm.ui.RolesPanel, OO.ui.PanelLayout );

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.build = function () {
	this.$heading = $( '<p>' )
		.text( mw.msg( 'wikifarm-access-roles-heading' ) );

	// Create tabs
	this.tabLayout = new OO.ui.IndexLayout( {
		expanded: false,
		framed: false,
		autoFocus: false
	} );

	this.groupsTab = new OO.ui.TabPanelLayout( 'groups', {
		label: mw.msg( 'wikifarm-access-tab-groups' ),
		expanded: false
	} );

	this.usersTab = new OO.ui.TabPanelLayout( 'users', {
		label: mw.msg( 'wikifarm-access-tab-users' ),
		expanded: false
	} );

	// Create stores for both tabs
	this.groupStore = new OOJSPlus.ui.data.store.RemoteRestStore( {
		path: 'bluespice/farm/v1/access/assignments',
		filter: {
			entity_type: { // eslint-disable-line camelcase
				type: 'string',
				operator: 'eq',
				value: 'group'
			}
		}
	} );
	this.groupStore.connect( this, {
		loaded: 'updateGroupNumberBadge',
		reload: 'updateGroupNumberBadge'
	} );

	this.userStore = new OOJSPlus.ui.data.store.RemoteRestStore( {
		path: 'bluespice/farm/v1/access/assignments',
		filter: {
			entity_type: { // eslint-disable-line camelcase
				type: 'string',
				operator: 'eq',
				value: 'user'
			}
		}
	} );
	this.userStore.connect( this, {
		loaded: 'updateUserNumberBadge',
		reload: 'updateUserNumberBadge'
	} );

	this.buildGroupTab();
	this.buildUserTab();
	this.tabLayout.addTabPanels( [ this.groupsTab, this.usersTab ] );

	this.$element.append( this.$heading, this.tabLayout.$element );
};

/**
 * Label the grid's search field and give its "clear" indicator a tooltip,
 * matching the aria-label OOUI sets on it.
 *
 * @param {OOJSPlus.ui.data.GridWidget} grid
 * @param {string} ariaLabel
 */
ext.bluespiceWikiFarm.ui.RolesPanel.prototype.labelSearchInput = function ( grid, ariaLabel ) {
	const input = grid.externalFilter.input;
	input.$input.attr( 'aria-label', ariaLabel );
	input.$indicator.attr( 'title', OO.ui.msg( 'ooui-item-remove' ) );
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.buildGroupTab = function () {
	this.addGroupButton = new OO.ui.ButtonWidget( {
		label: mw.msg( 'wikifarm-access-add-role-assignment' ),
		icon: 'add',
		flags: [ 'progressive' ],
		framed: false
	} );
	this.addGroupButton.connect( this, {
		click: () => {
			this.onAddRoleAssignment( 'group' );
		}
	} );

	this.$groupToolbar = new OO.ui.HorizontalLayout( {
		classes: [ 'bs-access-roles-toolbar' ],
		items: [ this.addGroupButton ]
	} );
	this.groupsTab.$element.append( this.$groupToolbar.$element );

	this.groupGrid = this.buildGrid( this.groupStore, 'group' );
	this.labelSearchInput( this.groupGrid, mw.msg( 'wikifarm-access-filter-groups' ) );
	this.groupsTab.$element.append( this.groupGrid.$element );
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.buildUserTab = function () {
	this.addUserRoleButton = new OO.ui.ButtonWidget( {
		label: mw.msg( 'wikifarm-access-add-role-assignment' ),
		icon: 'add',
		flags: [ 'progressive' ],
		framed: false
	} );
	this.addUserRoleButton.connect( this, {
		click: () => {
			this.onAddRoleAssignment( 'user' );
		}
	} );

	this.$userToolbar = new OO.ui.HorizontalLayout( {
		classes: [ 'bs-access-roles-toolbar' ],
		items: [ this.addUserRoleButton ]
	} );
	this.usersTab.$element.append( this.$userToolbar.$element );

	// Build user grid
	this.userGrid = this.buildGrid( this.userStore, 'user' );
	this.labelSearchInput( this.userGrid, mw.msg( 'wikifarm-access-filter-users' ) );
	this.usersTab.$element.append( this.userGrid.$element );
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.updateGroupNumberBadge = function () {
	const numberOfGroups = this.groupStore.getTotal();
	const $badgeGroups = $( '<span>' ).addClass( 'wikifarm-tab-badge' ).text( numberOfGroups );
	const groupLabel = mw.msg( 'wikifarm-access-tab-groups' );
	this.groupsTab.tabItem.setLabel(
		new OO.ui.HtmlSnippet( $( '<span>' ).text( groupLabel ).append( $badgeGroups ) )
	);
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.updateUserNumberBadge = function () {
	const numberOfUsers = this.userStore.getTotal();
	const $badgeUser = $( '<span>' ).addClass( 'wikifarm-tab-badge' ).text( numberOfUsers );
	const userLabel = mw.msg( 'wikifarm-access-tab-users' );
	this.usersTab.tabItem.setLabel(
		new OO.ui.HtmlSnippet( $( '<span>' ).text( userLabel ).append( $badgeUser ) )
	);
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.buildGrid = function ( store, entityType ) {
	const columns = {
		entity_key: { // eslint-disable-line camelcase
			type: 'text',
			sortable: true,
			headerText: entityType === 'group' ?
				mw.msg( 'wikifarm-access-column-group' ) :
				mw.msg( 'wikifarm-access-column-user' ),
			valueParser: function ( value, row ) {
				const $container = $( '<span>' ).addClass( 'bs-access-group-entity' );
				if ( row.entity_type === 'user' ) {
					$container.append( new OOJSPlus.ui.widget.UserWidget( {
						user_name: row.entity_key // eslint-disable-line camelcase
					} ).$element );
				} else if ( row.entity_type === 'group' ) {
					const icon = new OO.ui.IconWidget( { icon: 'userGroup' } );
					const $label = $( '<span>' ).text( row.entity_key );
					$container.append( icon.$element, $label );
				}
				if ( row.is_global_assignment ) {
					$container.append(
						$( '<span>' ).addClass( 'bs-access-global-badge' )
							.text( mw.msg( 'wikifarm-global-label' ) )
					);
				}
				return $container;
			}
		},
		role: {
			width: 150,
			type: 'text',
			sortable: true,
			headerText: mw.msg( 'wikifarm-ui-access-field-role' ),
			filter: {
				type: 'list',
				list: [
					{ data: 'reader', label: mw.msg( 'wikifarm-ui-role-label-reader' ) },
					{ data: 'editor', label: mw.msg( 'wikifarm-ui-role-label-editor' ) },
					{ data: 'reviewer', label: mw.msg( 'wikifarm-ui-role-label-reviewer' ) },
					{ data: 'admin', label: mw.msg( 'wikifarm-ui-role-label-admin' ) }
				]
			},
			valueParser: function ( value ) {
				// * wikifarm-ui-role-label-reader
				// * wikifarm-ui-role-label-editor
				// * wikifarm-ui-role-label-reviewer
				// * wikifarm-ui-role-label-admin
				return mw.msg( 'wikifarm-ui-role-label-' + value );
			}
		},
		actionInfo: {
			type: 'action',
			title: mw.msg( 'wikifarm-ui-access-action-group-info' ),
			actionId: 'info',
			icon: 'info',
			headerText: mw.msg( 'wikifarm-ui-access-grid-header-group-info-label' ),
			invisibleHeader: true,
			width: 30,
			visibleOnHover: true,
			shouldShow: ( row ) => row.entity_type === 'group'
		},
		actionEdit: {
			type: 'action',
			title: mw.msg( 'wikifarm-ui-access-action-edit' ),
			actionId: 'edit',
			icon: 'edit',
			headerText: mw.msg( 'wikifarm-ui-access-action-edit' ),
			invisibleHeader: true,
			width: 30,
			visibleOnHover: true,
			shouldShow: ( row ) => this.wikiFarmIsRoot || !row.is_global_assignment
		},
		actionDelete: {
			type: 'action',
			title: mw.msg( 'wikifarm-ui-access-action-delete' ),
			actionId: 'delete',
			icon: 'trash',
			headerText: mw.msg( 'wikifarm-ui-access-action-delete' ),
			invisibleHeader: true,
			width: 30,
			visibleOnHover: true,
			shouldShow: ( row ) => this.wikiFarmIsRoot || !row.is_global_assignment
		}
	};

	const grid = new OOJSPlus.ui.data.GridWidget( {
		store: store,
		columns: columns,
		multiSelect: false,
		filtering: { showQueryField: true }
	} );

	grid.connect( this, {
		action: function ( action, row ) {
			this.onGridAction( action, row, store );
		}
	} );

	return grid;
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.onGridAction = function ( action, row, store ) { // eslint-disable-line no-unused-vars
	if ( action === 'info' ) {
		const config = ext.bluespiceWikiFarm._config(); // eslint-disable-line no-underscore-dangle
		const pageName = mw.config.get( 'wgPageName' ) + '#roles';
		if ( config.instanceId === 'w' ) {
			window.location.href = mw.util.getUrl( 'Special:UserManager', {
				group: row.entity_key,
				backTo: pageName
			} );
			return;
		}
		const backTo = config.instanceInterwiki + ':' + pageName;
		const groupName = mw.util.rawurlencode( row.entity_key );
		const url = mw.config.get( 'wgServer' ) + '/wiki/Special:UserManager?group=' + groupName + '&backTo=' + backTo;
		window.location.href = url;
		return;
	}
	if ( action === 'edit' ) {
		if ( !row ) {
			return;
		}
		this.openDialog(
			new ext.bluespiceWikiFarm.ui.dialog.EditAccessAssignmentDialog( {
				allowGlobalAssignments: this.wikiFarmIsRoot,
				entity: row,
				type: row.entity_type
			} ),
			( data ) => {
				if ( data.action === 'submit' ) {
					this.reloadAll();
				}
			}
		);
	}
	if ( action === 'delete' ) {
		if ( !row ) {
			return;
		}
		OO.ui.confirm( mw.msg( 'wikifarm-ui-access-confirm-delete-assignment' ), {
			actions: [
				{
					label: mw.msg( 'wikifarm-ui-access-confirm-delete-action-remove' ),
					flags: [ 'destructive' ],
					action: 'accept'
				},
				{
					label: mw.msg( 'cancel' ),
					action: 'cancel'
				}
			]
		} )
			.then( ( confirmed ) => {
				if ( confirmed ) {
					$.ajax( {
						url: mw.util.wikiScript( 'rest' ) + '/bluespice/farm/v1/access/assign',
						type: 'POST',
						data: JSON.stringify( {
							entityType: row.entity_type,
							entityKey: row.entity_key,
							roleName: '',
							globalAssignment: row.is_global_assignment
						} ),
						dataType: 'json',
						contentType: 'application/json; charset=UTF-8'
					} ).then( () => {
						this.reloadAll();
					}, () => {
						OO.ui.alert( mw.msg( 'wikifarm-ui-access-error-delete-assignment' ) );
					} );
				}
			} );
	}
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.onAddRoleAssignment = function ( type ) {
	this.openDialog(
		new ext.bluespiceWikiFarm.ui.dialog.AddRoleAssignmentDialog( {
			allowGlobalAssignments: this.wikiFarmIsRoot,
			type: type
		} ),
		( data ) => {
			if ( data.action === 'submit' ) {
				this.reloadAll();
			}
		}
	);
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.openDialog = function ( dialog, callback ) {
	const wm = OO.ui.getWindowManager();
	wm.addWindows( [ dialog ] );
	wm.openWindow( dialog ).closed.then( callback );
};

ext.bluespiceWikiFarm.ui.RolesPanel.prototype.reloadAll = function () {
	this.groupStore.reload();
	this.userStore.reload();
};
