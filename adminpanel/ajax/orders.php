<?php
Http::isAjaxRequest('post', true);
$model = Http::fromPost('model');
$field = Http::fromPost('model_field');

if(Http::requestHas('orders_update_data', 'model', 'model_field', 'adminpanel_csrf_token') &&
   Registry::checkModel($model) &&  Http::fromPost('adminpanel_csrf_token') === $admin_panel -> createCSRFToken())
{
	$model = new $model();
	$orders = [];
	
	if($object = $model -> getElement($field))
		if($object -> getType() === 'order')
			foreach(explode('_', Http::fromPost('orders_update_data')) as $value)
			{
				$data = explode('-', $value);
				$orders[intval($data[0])] = intval($data[1]);
			}
	
	if(count($orders) && $model -> checkDisplayParam('update_actions'))
		$model -> updateOrderField($field, $orders);
}