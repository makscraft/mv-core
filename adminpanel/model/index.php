<?php
include_once '../../config/autoload.php';

$query = str_replace('model=', 'action=index&model=', Http::fromServer('QUERY_STRING', ''));
Http::redirect(Registry::get('AdminPanelPath').'?'.$query);