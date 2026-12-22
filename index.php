<?php

/*
 * Entry point for a web server whose document root is the project folder,
 * not /public (for example a local Apache vhost). The root .htaccess sends
 * every request here, except real files under /public (css, js, fonts,
 * uploads), which Apache serves directly.
 */
require __DIR__.'/public/index.php';
