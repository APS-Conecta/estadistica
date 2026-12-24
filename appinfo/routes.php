<?php

declare(strict_types=1);

// The internal routes (English URLs, farmacia's language split). The OCS
// surface (Slice 4 on) registers by attribute on ApiController, under Spanish
// resource names.
return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// The admin section's actions. Every one is delegated by the
		// #[AuthorizedAdminSetting] on its controller method and by nothing
		// else — no group check in code (docs/adr/0003).
		['name' => 'admin#window', 'url' => '/admin/window', 'verb' => 'PUT'],
		['name' => 'admin#drop', 'url' => '/admin/drop', 'verb' => 'POST'],
		['name' => 'admin#ingests', 'url' => '/admin/ingests', 'verb' => 'GET'],
		['name' => 'admin#piv', 'url' => '/admin/piv', 'verb' => 'PUT'],
		['name' => 'admin#metas', 'url' => '/admin/goals', 'verb' => 'GET'],
		['name' => 'admin#goals', 'url' => '/admin/goals', 'verb' => 'PUT'],
		['name' => 'admin#forms', 'url' => '/admin/forms', 'verb' => 'GET'],
		['name' => 'admin#addForm', 'url' => '/admin/forms', 'verb' => 'POST'],
		['name' => 'admin#planillaSettings', 'url' => '/admin/planillas', 'verb' => 'GET'],
		['name' => 'admin#planillas', 'url' => '/admin/planillas', 'verb' => 'PUT'],
		['name' => 'admin#planillaGroups', 'url' => '/admin/planillas/groups', 'verb' => 'PUT'],
		['name' => 'admin#planillaSeries', 'url' => '/admin/planillas/series', 'verb' => 'PUT'],
		['name' => 'admin#archivo', 'url' => '/admin/archivos', 'verb' => 'POST'],
		['name' => 'admin#archivoSheets', 'url' => '/admin/archivos/hojas', 'verb' => 'GET'],
		['name' => 'admin#removeArchivo', 'url' => '/admin/archivos/{id}', 'verb' => 'DELETE'],
		['name' => 'admin#readArchivo', 'url' => '/admin/archivos/{id}/leer', 'verb' => 'POST'],
		['name' => 'admin#archivoPreguntas', 'url' => '/admin/archivos/{id}/preguntas', 'verb' => 'GET'],
	],
];
