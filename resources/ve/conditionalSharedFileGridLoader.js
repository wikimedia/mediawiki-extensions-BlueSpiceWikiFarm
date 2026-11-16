const config = ext.bluespiceWikiFarm._config(); // eslint-disable-line no-underscore-dangle

if ( !( config.useSharedResources && config.sharedWikiRestUrl ) ) {
	return;
}

if ( !mw.loader.getState( 'ext.enhancedstandarduis.filelist.panel' ) ) {
	return;
}

mw.loader.using( 'ext.bluespice.wikiFarm.ve.sharedFileGrid' );
