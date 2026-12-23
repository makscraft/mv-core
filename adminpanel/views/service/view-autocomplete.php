<?php
Http::isAjaxRequest('get', true);
$model = Http::fromGet('model');
$field = Http::fromGet('field');
$request = htmlspecialchars(Http::fromGet('query'), ENT_QUOTES);

if(!Registry::checkModel($model) || !$field)
    exit();

$model = new $model();

if(!$object = $model -> loadRelatedData() -> getElement($field))
    exit();

if($object -> getType() == "parent")
{			
    $object -> setSelfModel(get_class($model));
    
    if($id = Http::fromGet('id'))
    {				
        $object -> setSelfId(intval($id)) -> getAvailbleParents($model -> getTable());				
        $result = $object -> getDataForAutocomplete($request, Database::instance());
    }
    else if($ids = Http::fromGet('ids'))
    {
        $ids = explode(',', $ids);
        $object -> getAvailbleParents($model -> getTable());
        $result = $model -> getParentsForMultiAutocomplete($request, $ids);
    }
    else
    {
        $object -> getAvailbleParents($model -> getTable());
        $result = $object -> getDataForAutocomplete($request, Database::instance());
    }
}
else
    $result = $object -> getDataForAutocomplete($request, Database::instance());
    
if(isset($result["query"]))
    $result["query"] = htmlspecialchars_decode($result["query"], ENT_QUOTES);

Http::responseJson($result);