<?php if (! defined('BASEPATH')) exit('No direct script access allowed');
/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	http://codeigniter.com/user_guide/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There area two reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router what URI segments to use if those provided
| in the URL cannot be matched to a valid route.
|
*/

$route['bye/(:any)'] = 'tools/bye/$1';
$route['hello/(:any)'] = 'tools/index/$1';  // works

$route['attachments/message'] = 'attachments/message/$1';

$route['membres/renommer'] = 'membre/renommer';

// Forms module - public endpoints
// Images publiques du club (type de fichiers « public »), sans authentification
$route['public_files/(.+)'] = 'public_files/image/$1';

$route['forms/submit/(:any)'] = 'forms_public/submit/$1';
$route['forms/upload/(:any)'] = 'forms_public/upload_submit/$1';
$route['forms/subform-status/(:any)'] = 'forms_public/subform_status/$1';
$route['forms/subform-reset/(:any)/(:any)'] = 'forms_public/subform_reset/$1/$2';
$route['forms/(:any)'] = 'forms_public/index/$1';

// Pages statiques : actions nommées, puis pages/<slug> pour la lecture.
// Les noms d'action sont réservés (Pages_model::RESERVES).
$route['pages/(voir|image|markdown|pdf|archive)/(.+)'] = 'pages/$1/$2';
// Anciennes adresses des procédures, reprises en pages (migration 194)
$route['procedures/view/(:num)'] = 'pages/procedure/$1';
$route['procedures/pdf/(:num)'] = 'pages/procedure/$1/pdf';
$route['pages/([a-z0-9-]+)'] = 'pages/voir/$1';

$route['default_controller'] = "welcome";
$route['404_override'] = '';

// $route['tools'] = 'Tools';

/* End of file routes.php */
/* Location: ./application/config/routes.php */
