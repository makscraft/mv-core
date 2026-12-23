<?php 
Http::isAjaxRequest('post', true);

//Process of garbage cleanup
if(Http::requestHas('empty-recycle-bin'))
{
	$model = new Garbage();
	
	if($admin_panel -> user -> checkModelRights("garbage", "delete"))
		if(Http::fromPost('empty-recycle-bin') === 'count') //If just count records to delete from garbage
		{
			if(!$garbage_number = Database::instance() -> getCount("garbage"))
				exit();
			
			$arguments = ['number' => $garbage_number, 'records' => '*number'];
			Http::responseText(I18n::locale('number-records', $arguments));
		}
		else if(Http::fromPost('empty-recycle-bin') === 'process' && Http::requestHas('iterations-left')) //Process of final delete of records
		{
			sleep(1);
			set_time_limit(180);			
			
			$model -> emptyGarbage(50);
			
			if(intval(Http::fromPost('iterations-left')) === 1)
			{
				Filemanager::makeModelsFilesCleanUp();
				FlashMessages::add('success', I18n::locale('done-delete'));
			}
		}
	
	Http::responseText('');
}

//Response when call bulk operation in main table of model in admin panel
$xml = "<response>\n";
$model = Http::fromPost('model');
$action = Http::fromPost('action');
$ids = Http::fromPost('ids', '');
$value = Http::fromPost('value');

if($model && (Registry::checkModel($model) || $model === 'garbage'))
{
	$ids = explode(',', $ids);
	$simple_types = array("date", "date_time", "int", "float");
	
	if($action != 'delete' && $action != 'restore')
	{
		$model = new $model();
		$object = $model -> getElement($action);
		
		if(!$object)
			$xml .= "<error>1</error>\n";
		else if($object -> getType() == 'bool')
		{
			$key = $value ? 'yes' : 'no';
			$xml .= "<value>".I18n::locale($key)."</value>\n";
		}
		else if($object -> getType() == 'enum')
		{
			if($object -> getProperty("long_list"))
				$xml .= "<long_list>".intval($object -> getProperty("long_list"))."</long_list>\n";
			else
				$xml .= "<values_list>\n".$object -> getDataForMultiAction()."</values_list>\n";
			
			$empty_value = $object -> getProperty("required") ? false : $object -> getProperty("empty_value");			
			$xml .= "<empty_value>".intval($empty_value)."</empty_value>\n";
		}
		else if($object -> getType() == 'parent')
		{
			if($object -> getProperty("long_list"))
				$xml .= "<long_list>".intval($object -> getProperty("long_list"))."</long_list>\n";
			else
				$xml .= "<values_list>\n".$model -> defineAvailableParents($ids)."</values_list>\n";
		}
		else if(($object -> getType() == 'many_to_many' ||  $object -> getType() == 'group') && 
		        ($value === "add" || $value === "remove"))
		{
			if($object -> getProperty("long_list"))
				$xml .= "<long_list>".intval($object -> getProperty("long_list"))."</long_list>\n";
			else
				$xml .= "<values_list>\n".$object -> getDataForMultiAction()."</values_list>\n";
		}
		else if(!in_array($object -> getType(), $simple_types))
			$xml .= "<error>1</error>\n";
			
		if($object)
		{
			$xml .= "<caption>".$object -> getCaption()."</caption>\n";
			$xml .= "<type>".$object -> getType()."</type>\n";
		}
	}
	
	if($action === 'delete' || $action === 'restore')
	{
		$arguments = array('number' => count($ids), 'records' => '*number');
		$xml .= "<number_records>".I18n::locale('number-records', $arguments)."</number_records>\n";
	}
	else
	{
		$arguments = array('number' => count($ids), 'for-record' => '*number');
		$xml .= "<number_records>".I18n::locale('number-for-records', $arguments)."</number_records>\n";
	}
}
else
	$xml .= "<error>1</error>\n";

$xml .= "</response>\n";

Http::responseXml($xml);