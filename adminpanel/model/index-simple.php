<?php
include_once '../../config/autoload.php';

$query = str_replace('model=', 'action=simple&model=', Http::fromServer('QUERY_STRING', ''));
Http::redirect(Registry::get('AdminPanelPath').'?'.$query);