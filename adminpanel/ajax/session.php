<?php
Http::isAjaxRequest('post', true);

if(Http::fromPost('check'))
	Http::responseText('1');

if(Http::fromPost('get-online-users'))
	Http::responseJson($admin_panel -> user -> session -> checkOnlineUsers());

if($theme = Http::fromPost('change-theme'))
{
	if($theme !== 'light' && $theme !== 'dark')
		Http::sendStatusCodeHeader(400, true);

	$admin_panel -> updateUserSessionSetting('color-theme', $theme);

	Http::responseJson([
		'css_class' => $theme === 'dark' ? 'dark-theme' : '',
		'button_title' => I18n::locale(($theme === 'dark' ? 'light' : 'dark').'-mode'),
		'button_data' => $theme === 'dark' ? 'light' : 'dark'
	]);
}