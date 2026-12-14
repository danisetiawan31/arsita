/*
 * The employee web app is for iPhone and iPad only; Android users get the native app.
 * Load this first in <head> so no other script (auto login, camera) runs when blocked.
 * This is guidance for honest users, not security: a User-Agent can be faked.
 * The API is not restricted, so the Android app can keep using it.
 */
(function () {
	'use strict';

	var ua = navigator.userAgent || '';
	var touch = navigator.maxTouchPoints || 0;

	// Android "Desktop site" mode drops the word Android and claims to be Linux.
	var android = /Android/i.test(ua) || (/X11; Linux/.test(ua) && touch > 1);
	// iPadOS, and iOS "Request Desktop Website", claim to be a Mac. Macs have no touch screen.
	var ios = !android && (/iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && touch > 1));

	if (ios) {
		return;
	}

	var message = android
		? 'Please use the app from Play Store'
		: 'This page is only available on iPhone and iPad.';

	if (window.stop) {
		window.stop();
	}
	document.documentElement.innerHTML =
		'<head><meta charset="utf-8">' +
		'<meta name="viewport" content="width=device-width, initial-scale=1">' +
		'<title>ARSITA</title></head>' +
		'<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;' +
		'background:#0f172a;color:#f8fafc;font:600 20px/1.5 system-ui,sans-serif;text-align:center">' +
		'<p style="padding:24px;max-width:22em">' + message + '</p></body>';
})();
