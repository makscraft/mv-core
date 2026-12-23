<?php
Http::isAjaxRequest('post', true);
$model = Http::fromGet('model-name');
$field = Http::fromGet('field-name');
$json = [];

if($model && $field && Http::hasUploadedFiles($field))
{
	Filemanager::cleanTemporaryFiles(['uploads', 'uploads/admin']);
	
	if(Registry::checkModel($model))
		$json = (new $model) -> uploadMultiImages($field);
	else
		$json = ['error' => I18n::locale('upload-file-error')];
}

Http::responseJson($json);