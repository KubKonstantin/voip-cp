<?php
// The Dockerfile replaces this file with a symlink to the live legacy
// db.inc.php. Fail closed if deployed outside the supplied Docker build.
require '/var/www/html/opensips-cp/config/db.inc.php';
