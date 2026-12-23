<?php
Http::isAjaxRequest('post', true);
$model = Http::fromPost('model');
$model_display_fields = Http::fromPost('model_display_fields');

if($model && $model_display_fields && Registry::checkModel($model))
{
	$model = new $model();
	$passed_fields = explode(',', $model_display_fields);
	$checked_fields = [];
	
	foreach($passed_fields as $name)
		if($model -> getElement($name) || $name == 'id')
			$checked_fields[] = $name;

	
	if(count($checked_fields))
	{
		$settings = $admin_panel -> updateModelSessionSetting(
			$model -> getModelClass(),
			'display-fields',
			implode(',', $checked_fields));

		$admin_panel -> user -> saveSettings($settings); 
	}
}
else if($skin = Http::fromPost('set-user-skin'))
	Http::responseText($admin_panel -> user -> setUserSkin($skin));