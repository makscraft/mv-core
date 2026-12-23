<?php
Http::isAjaxRequest('post', true);
$filemanager = new Filemanager();
$filemanager -> setUser($admin_panel -> user);

if($number = Http::fromPost('number_files', 0))
{
	$text = I18n::locale('number-files', ['number' => intval($number), 'files' => '*number']);
	Http::responseText($text);
}