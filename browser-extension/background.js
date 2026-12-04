/* Clicking the toolbar button opens the side panel, which stays open while you pick things on the page. */
chrome.runtime.onInstalled.addListener( () => {
	chrome.sidePanel.setPanelBehavior( { openPanelOnActionClick: true } ).catch( () => {} );
} );
chrome.runtime.onStartup.addListener( () => {
	chrome.sidePanel.setPanelBehavior( { openPanelOnActionClick: true } ).catch( () => {} );
} );
