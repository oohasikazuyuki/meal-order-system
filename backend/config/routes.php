<?php
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return static function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    $routes->prefix('Api', function (RouteBuilder $routes): void {
        $routes->setExtensions(['json']);

        $routes->connect('/menus/copy-routine', ['controller' => 'Menus', 'action' => 'copyRoutine'], ['_method' => 'POST']);
        $routes->connect('/menus/schedule-routine', ['controller' => 'Menus', 'action' => 'scheduleRoutine'], ['_method' => 'POST']);
        $routes->resources('Menus', ['only' => ['index', 'create', 'delete']]);

        $routes->resources('OrderQuantities', ['only' => ['index', 'create', 'delete']]);

        $routes->connect('/auth/login',  ['controller' => 'Auth', 'action' => 'login'],  ['_name' => 'auth_login',  '_method' => 'POST']);
        $routes->connect('/auth/logout', ['controller' => 'Auth', 'action' => 'logout'], ['_name' => 'auth_logout', '_method' => 'POST']);
        $routes->connect('/auth/me',     ['controller' => 'Auth', 'action' => 'me'],     ['_name' => 'auth_me',     '_method' => 'GET']);
        $routes->connect('/auth/kamaho/start', ['controller' => 'Auth', 'action' => 'kamahoStart'], ['_method' => 'POST']);
        $routes->connect('/auth/kamaho/callback', ['controller' => 'Auth', 'action' => 'kamahoCallback'], ['_method' => 'POST']);
        $routes->connect('/auth/kamaho-link', ['controller' => 'Auth', 'action' => 'kamahoLink'], ['_name' => 'auth_kamaho_link', '_method' => 'GET']);
        $routes->connect('/auth/kamaho-link', ['controller' => 'Auth', 'action' => 'updateKamahoLink'], ['_method' => 'PUT']);

        $routes->resources('Users', ['only' => ['index', 'create', 'update', 'delete']]);

        // 食数管理システムとの連携（kamaho の許可画面で連携する）
        $routes->connect('/kamaho-link/start', ['controller' => 'KamahoLink', 'action' => 'start'], ['_method' => 'POST']);
        $routes->connect('/kamaho-link/callback', ['controller' => 'KamahoLink', 'action' => 'callback'], ['_method' => 'POST']);
        $routes->connect('/kamaho-link/unlink', ['controller' => 'KamahoLink', 'action' => 'unlink'], ['_method' => 'POST']);

        // 部屋: kamaho同期カスタムルートを先に定義
        $routes->connect('/rooms/kamaho-login', ['controller' => 'Rooms', 'action' => 'kamahoLogin'], ['_method' => 'POST']);
        $routes->connect('/rooms/sync-kamaho', ['controller' => 'Rooms', 'action' => 'syncKamaho'], ['_method' => 'POST']);
        $routes->resources('Rooms', ['only' => ['index', 'create', 'delete']]);

        $routes->resources('Blocks', ['only' => ['index', 'create', 'delete']]);

        $routes->resources('BlockOrderQuantities', ['only' => ['index', 'create']]);

        $routes->resources('MenuIngredients', ['only' => ['index', 'create']]);

        $routes->resources('MenuMasters', ['only' => ['index', 'create', 'update', 'delete']]);

        $routes->resources('Suppliers', ['only' => ['index', 'create', 'update', 'delete']]);
        // 仕入先テンプレート操作（resourcesより前に定義してマッチ優先度を確保）
        $routes->connect('/suppliers/:id/template', ['controller' => 'Suppliers', 'action' => 'uploadTemplate'],   ['_method' => 'POST',   'pass' => ['id']]);
        $routes->connect('/suppliers/:id/template', ['controller' => 'Suppliers', 'action' => 'deleteTemplate'],   ['_method' => 'DELETE', 'pass' => ['id']]);
        $routes->connect('/suppliers/:id/template', ['controller' => 'Suppliers', 'action' => 'downloadTemplate'], ['_method' => 'GET',    'pass' => ['id']]);

        $routes->connect('/order-sheets/calculate',  ['controller' => 'OrderSheets', 'action' => 'calculate'],  ['_method' => 'GET']);
        $routes->connect('/order-sheets/inventory',  ['controller' => 'OrderSheets', 'action' => 'inventory'],  ['_method' => 'GET']);
        $routes->connect('/order-sheets/download',  ['controller' => 'OrderSheets', 'action' => 'download'],  ['_method' => ['GET', 'POST']]);
        $routes->connect('/order-sheets/pdf',       ['controller' => 'OrderSheets', 'action' => 'pdf'],       ['_method' => ['GET', 'POST']]);

        // 生協発注
        $routes->connect('/coop-orders/items', ['controller' => 'CoopOrders', 'action' => 'items'], ['_method' => 'GET']);
        $routes->resources('CoopOrders', ['only' => ['index', 'create']]);

        $routes->connect('/menu-table/excel', ['controller' => 'MenuTable', 'action' => 'excel'], ['_method' => 'GET']);
        $routes->connect('/menu-table/pdf',   ['controller' => 'MenuTable', 'action' => 'pdf'],   ['_method' => 'GET']);
        $routes->connect('/menu-table',       ['controller' => 'MenuTable', 'action' => 'index'], ['_method' => 'GET']);
        $routes->connect('/ai/menu-suggest',  ['controller' => 'Ai', 'action' => 'menuSuggest'], ['_method' => 'POST']);
        $routes->connect('/ai/menu-master-draft', ['controller' => 'Ai', 'action' => 'menuMasterDraft'], ['_method' => 'POST']);
        $routes->connect('/ai/menu-master-bulk', ['controller' => 'Ai', 'action' => 'menuMasterBulk'], ['_method' => 'POST']);

        $routes->resources('BirthdayMenuDates', ['only' => ['index', 'create', 'update', 'delete']]);

        $routes->connect(
            '/kamaho-meal-counts',
            ['controller' => 'KamahoMealCounts', 'action' => 'index']
        );
    });
};
