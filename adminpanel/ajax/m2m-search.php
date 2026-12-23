<?php
Http::isAjaxRequest('post', true);
$model = Http::fromPost('model');

if(Registry::checkModel($model) && Http::requestHas('field', 'query'))
{
	$model = new $model();
	$model -> loadRelatedData();
	$object = $model -> getElement(Http::fromPost('field'));

	$ids_data = explode(',', Http::fromPost('ids', ''));
	$self_id = Http::fromPost('self_id', null);
	$request = htmlspecialchars(Http::fromPost('query'), ENT_QUOTES);
	$ids = [];
	
	foreach($ids_data as $id)
		if(intval($id))
			$ids[] = intval($id);
	
	if(is_object($object))
		Http::responseHtml($object -> getOptionsForSearch($request, $ids, $self_id));
}