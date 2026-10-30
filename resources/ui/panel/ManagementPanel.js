ext.bluespiceWikiFarm.ui.ManagementPanel = function ( config ) { // eslint-disable-line no-unused-vars
	ext.bluespiceWikiFarm.ui.ManagementPanel.parent.call( this, {
		expanded: false,
		padded: true
	} );

	this.selectedRow = null;
	this.canAdd = true;
	this.limits = null;
	this.enableImportExport = config.enableImportExport || false;

	this.$noticeCnt = $( '<div>' ).css( 'margin-bottom', '20px' );
	this.$element.append( this.$noticeCnt );
	this.makeGrid();
	this.makeActions();
	this.evaluateLimits();
};

OO.inheritClass( ext.bluespiceWikiFarm.ui.ManagementPanel, OO.ui.PanelLayout );

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.evaluateLimits = function () {
	$.ajax( { url: mw.util.wikiScript( 'rest' ) + '/bluespice/farm/v1/limits' } ).done(
		( data ) => {
			if ( !data ) {
				return;
			}
			if ( !data.limited ) {
				return;
			}
			this.canAdd = data.active < data.limit;
			this.limits = data;
			this.addLimitBanner();
			if ( !this.buttons || this.canAdd ) {
				return;
			}
			for ( let i = 0; i < this.buttons.length; i++ ) {
				const btnData = this.buttons[ i ].getData();
				if ( btnData.hasOwnProperty( 'mustBeAbleToAdd' ) && btnData.mustBeAbleToAdd ) {
					this.buttons[ i ].setDisabled( true );
				}
			}
		}
	);
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.addLimitBanner = function () {
	this.$noticeCnt.children().remove();
	if ( !this.canAdd ) {
		this.$noticeCnt.prepend( new OO.ui.MessageWidget( {
			type: 'warning',
			label: mw.message( 'wikifarm-error-instance-limit-reached', this.limits.limit ).text()
		} ).$element );

	} else {
		this.$noticeCnt.prepend( new OO.ui.MessageWidget( {
			type: 'info',
			label: mw.message( 'wikifarm-instance-limit-banner', this.limits.active, this.limits.limit ).text()
		} ).$element );
	}
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.makeGrid = function () {
	this.grid = new ext.bluespiceWikiFarm.ui.InstancesGrid( {} );

	this.grid.getStore().connect( this, {
		load: 'setAbilities'
	} );
	this.grid.connect( this, {
		rowSelected: 'onRowSelected',
		datasetChange: 'onRowSelected'
	} );

	this.$element.append( this.grid.$element );
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.makeActions = function () {
	this.createButton = new OO.ui.ButtonWidget( {
		icon: 'add',
		label: mw.message( 'wikifarm-create-instance' ).plain(),
		flags: [ 'primary', 'progressive' ],
		href: this.getActionUrl( '_create' ),
		data: {
			action: 'create',
			mustBeSelected: false,
			mustBeAbleToAdd: true,
			mustBeComplete: false
		}
	} );
	this.cloneButton = new OO.ui.ButtonWidget( {
		icon: 'articleDisambiguation',
		label: mw.message( 'wikifarm-clone-instance' ).plain(),
		flags: [ 'progressive' ],
		href: this.getActionUrl( 'create' ),
		data: {
			action: 'clone',
			mustBeSelected: true,
			mustBeAbleToAdd: true,
			visibilityCallback: function ( row ) {
				return row && !row.suspended && !row.is_system;
			}
		}
	} );
	this.suspendButton = new OO.ui.ButtonWidget( {
		icon: 'pause',
		label: mw.message( 'wikifarm-suspend-instance' ).plain(),
		data: {
			action: 'suspend',
			mustBeSelected: true,
			visibilityCallback: function ( row ) {
				return row && !row.suspended && !row.is_system;
			}
		}
	} );
	this.deleteButton = new OO.ui.ButtonWidget( {
		icon: 'trash',
		label: mw.message( 'wikifarm-button-action-label-delete' ).plain(),
		flags: [ 'primary', 'destructive' ],
		data: {
			action: 'remove',
			mustBeSelected: true,
			mustBeComplete: false,
			visibilityCallback: function ( row ) {
				return row && !row.is_system;
			}
		}
	} );
	this.resumeButton = new OO.ui.ButtonWidget( {
		icon: 'play',
		label: mw.message( 'wikifarm-resume-instance' ).plain(),
		data: {
			action: 'resume',
			mustBeSelected: true,
			mustBeAbleToAdd: true,
			visibilityCallback: function ( row ) {
				return row && !!row.suspended;
			}
		}
	} );
	this.editButton = new OO.ui.ButtonWidget( {
		icon: 'edit',
		label: mw.message( 'wikifarm-edit-instance' ).plain(),
		data: {
			action: 'edit',
			mustBeSelected: true,
			visibilityCallback: function ( row ) {
				return row && !row.is_system;
			}
		}
	} );
	this.featuredButton = new OO.ui.ToggleButtonWidget( {
		icon: 'pushPin',
		label: mw.message( 'wikifarm-edit-instance-feature-btn-label' ).text(),
		title: mw.message( 'wikifarm-edit-instance-feature-btn-title' ).text(),
		data: {
			action: 'featured',
			mustBeSelected: true,
			selectionCallback: function ( row ) {
				return row && row.pinned;
			},
			visibilityCallback: function ( row ) {
				return row;
			}
		}
	} );
	this.exportButton = new OO.ui.ButtonWidget( {
		icon: 'download',
		label: mw.msg( 'wikifarm-export-instance' ),
		data: {
			action: 'export',
			mustBeSelected: true,
			mustBeComplete: true,
			visibilityCallback: function ( row ) {
				return row && !row.is_system;
			}
		}
	} );

	const createMenuButton = new OO.ui.ButtonMenuSelectWidget( {
		icon: 'expand',
		title: mw.msg( 'wikifarm-create-instance-menu-title' ),
		flags: [ 'primary', 'progressive' ],
		$overlay: true,
		menu: {
			horizontalPosition: 'end',
			items: [
				new OO.ui.MenuOptionWidget( {
					icon: 'upload',
					data: 'import',
					label: mw.msg( 'wikifarm-import-instance' ),
					flags: [ 'progressive' ]
				} )
			]
		}
	} );
	createMenuButton.menu.connect( this, {
		select: function ( item ) {
			if ( !item ) {
				return;
			}
			this.onButtonClick( { action: item.getData() } );
		}
	} );
	this.createButtonGroup = new OO.ui.ButtonGroupWidget( {
		data: {
			mustBeSelected: false,
			mustBeAbleToAdd: true,
			mustBeComplete: false
		},
		items: [
			this.createButton,
			createMenuButton
		]
	} );

	if ( this.enableImportExport ) {
		this.buttons = [
			this.createButtonGroup, this.cloneButton, this.editButton, this.featuredButton,
			this.exportButton, this.suspendButton, this.resumeButton, this.deleteButton
		];
	} else {
		this.buttons = [
			this.createButton, this.cloneButton, this.editButton, this.featuredButton,
			this.suspendButton, this.resumeButton, this.deleteButton
		];
	}

	const me = this;
	for ( let i = 0; i < this.buttons.length; i++ ) {
		this.buttons[ i ].connect( this.buttons[ i ], {
			click: function () {
				me.onButtonClick( this.getData() );
			}
		} );
		if ( this.buttons[ i ].getData().mustBeSelected ) {
			this.buttons[ i ].setDisabled( true );
		}
	}

	const panel = new OO.ui.HorizontalLayout( {
		items: this.buttons,
		classes: [ 'wikifarm-management-actions' ]
	} );
	panel.$element.insertBefore( this.grid.$element );

	this.setAbilities();
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.onButtonClick = function ( data ) {
	const action = data.action;
	if ( action === 'create' ) {
		this.redirect( '_create' );
		return;
	}
	if ( action === 'clone' ) {
		this.redirect( '_create/template', { template: '_clone', source: this.selectedRow.path } );
		return;
	}
	if ( action === 'edit' ) {
		this.redirect( this.selectedRow.path );
		return;
	}
	if ( action === 'featured' ) {
		const path = this.selectedRow.path;
		const isPinned = this.featuredButton.getValue();
		const pinnedData = { pinned: isPinned };
		$.ajax( {
			method: 'POST',
			url: this.generateSubmitUrl( path ),
			data: JSON.stringify( pinnedData ),
			contentType: 'application/json',
			dataType: 'json'
		} ).done( () => {
			const msg = isPinned ? 'wikifarm-instances-pinned-notification-success' :
				'wikifarm-instances-unpinned-notification-success';

			// The following messages are used here:
			// * wikifarm-instances-pinned-notification-success
			// * wikifarm-instances-unpinned-notification-success
			mw.notify( mw.message( msg ).text(),
				{ type: 'success' } );
			window.location.reload();
		} ).fail( () => {
			const errorMsg = isPinned ? 'wikifarm-instances-pinned-notification-error' :
				'wikifarm-instances-unpinned-notification-error';

			// The following messages are used here:
			// * wikifarm-instances-pinned-notification-error
			// * wikifarm-instances-unpinned-notification-error
			mw.notify( mw.message( errorMsg ).text(),
				{ type: 'error' } );
		} );
		return;
	}
	this.openTaskDialog( action, this.selectedRow );
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.redirect = function ( action, params ) {
	params = params || {};
	window.location.href = this.getActionUrl( action, params );
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.generateSubmitUrl = function ( path ) {
	const url = '/bluespice/farm/v1/instance/pin/' + path;
	return mw.util.wikiScript( 'rest' ) + url;
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.getActionUrl = function ( action, params ) {
	const title = mw.Title.makeTitle( -1, mw.config.get( 'wgCanonicalSpecialPageName' ) + '/' + action );
	return title.getUrl( params );
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.onRowSelected = function ( data ) {
	if ( !this.buttons ) {
		return;
	}
	if ( data && data.hasOwnProperty( 'item' ) ) {
		this.selectedRow = data.item;
	} else {
		this.selectedRow = null;
	}
	this.setAbilities();
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.setAbilities = function () {
	if ( !this.buttons ) {
		return;
	}
	for ( let i = 0; i < this.buttons.length; i++ ) {
		const btnData = this.buttons[ i ].getData();
		this.buttons[ i ].$element.show();
		this.buttons[ i ].setDisabled( false );
		if ( btnData.mustBeSelected ) {
			this.buttons[ i ].setDisabled( !this.selectedRow );
		}
		if ( !this.canAdd && btnData.hasOwnProperty( 'mustBeAbleToAdd' ) && btnData.mustBeAbleToAdd ) {
			this.buttons[ i ].setDisabled( true );
		}
		if ( btnData.hasOwnProperty( 'visibilityCallback' ) ) {
			if ( btnData.visibilityCallback( this.selectedRow ) ) {
				this.buttons[ i ].$element.show();
			} else {
				this.buttons[ i ].$element.hide();
			}
		}
		if ( btnData.hasOwnProperty( 'selectionCallback' ) ) {
			this.buttons[ i ].setValue( btnData.selectionCallback( this.selectedRow ) );
		}
		const mustBeComplete = btnData.mustBeComplete === undefined ? true : btnData.mustBeComplete;
		if ( this.selectedRow && mustBeComplete ) {
			this.buttons[ i ].setDisabled( !this.selectedRow.is_complete );
		}
	}
};

ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.openTaskDialog = function ( action, item ) {
	let dialog;
	switch ( action ) {
		case 'remove':
			dialog = new ext.bluespiceWikiFarm.ui.dialog.RemoveInstanceDialog( { path: item.path } );
			break;
		case 'suspend':
			dialog = new ext.bluespiceWikiFarm.ui.dialog.ConfirmDialog( {
				path: item.path,
				action: 'suspend',
				title: mw.message( 'wikifarm-suspend-instance' ).plain(),
				prompt: mw.message( 'wikifarm-suspend-prompt' ).plain()
			} );
			break;
		case 'resume':
			dialog = new ext.bluespiceWikiFarm.ui.dialog.ConfirmDialog( {
				path: item.path,
				action: 'resume',
				title: mw.message( 'wikifarm-resume-instance' ).plain(),
				prompt: mw.message( 'wikifarm-resume-prompt' ).plain()
			} );
			break;
		case 'export':
			dialog = new ext.bluespiceWikiFarm.ui.dialog.ExportInstanceDialog( { path: item.path } );
			break;
		case 'import':
			dialog = new ext.bluespiceWikiFarm.ui.dialog.ImportInstanceDialog();
			break;
	}

	if ( dialog ) {
		const windowManager = new OO.ui.WindowManager();
		$( document.body ).append( windowManager.$element );
		windowManager.addWindows( [ dialog ] );
		windowManager.openWindow( dialog ).closed.then( ( res ) => {
			$( document.body ).remove( windowManager.$element );
			if ( res && res.needsReload ) {
				this.jumpToPage( this.grid.paginator ? this.grid.paginator.currentPageIndex : 0 );
				this.evaluateLimits();
			}
		} );
	}
};

/**
 * Reloads the grid and jumps to the given (0-based) page index.
 *
 * @param {number} pageIndex
 * @return {jQuery.Promise}
 */
ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.jumpToPage = function ( pageIndex ) {
	const dfd = $.Deferred();

	this.grid.getStore().reload().done( () => {
		this.advanceToPage( pageIndex ).done( () => {
			dfd.resolve();
		} );
	} );

	return dfd.promise();
};

/**
 * Repeatedly triggers the grid's paginator "next" action until the given (0-based) page index
 * is reached.
 *
 * @param {number} pageIndex
 * @return {jQuery.Promise}
 */
ext.bluespiceWikiFarm.ui.ManagementPanel.prototype.advanceToPage = function ( pageIndex ) {
	const dfd = $.Deferred();

	if ( !this.grid.paginator || pageIndex <= 0 ) {
		dfd.resolve();
		return dfd.promise();
	}

	$.when( this.grid.paginator.next() ).done( () => {
		this.advanceToPage( pageIndex - 1 ).done( () => {
			dfd.resolve();
		} );
	} );

	return dfd.promise();
};
