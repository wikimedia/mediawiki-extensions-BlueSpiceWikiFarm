ext.bluespiceWikiFarm.ve.SharedFilesFileGrid = function () {
	ext.bluespiceWikiFarm.ve.SharedFilesFileGrid.super.apply( this, arguments );
	this.farmConfig = ext.bluespiceWikiFarm._config(); // eslint-disable-line no-underscore-dangle
};

OO.inheritClass( ext.bluespiceWikiFarm.ve.SharedFilesFileGrid, ext.enhancedUI.ve.MediaDialogFileGrid );

ext.bluespiceWikiFarm.ve.SharedFilesFileGrid.prototype.makeTabPanel = function () {
	return new OO.ui.TabPanelLayout( 'wikifarm-shared-files-grid-panel', {
		label: ve.msg( 'wikifarm-ve-shared-files-grid-title' ),
		padded: false
	} );
};

ext.bluespiceWikiFarm.ve.SharedFilesFileGrid.prototype.getFileGridRepo = function () {
	this.store = new OOJSPlus.ui.data.store.ForeignRestRemoteStore( {
		baseUrl: this.farmConfig.sharedWikiRestUrl,
		path: 'mws/v1/file-query-store',
		pageSize: this.pageSize,
		sorter: {
			timestamp: { direction: 'desc' }
		}
	} );
	return new ext.enhancedUI.panel.FilelistPanel( {
		store: this.store,
		rights: [],
		canSwitchModes: false,
		enablePreview: false,
		allowFileInfoDialog: false,
		$overlay: this.component.$overlay,
		mediaDialog: true,
		pageSize: 20
	} );
};
