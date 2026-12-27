<?php
/*
 * Copyright (C) 2011 OpenSIPS Project
 *
 * This file is part of opensips-cp, a free Web Control Panel Application for 
 * OpenSIPS SIP server.
 *
 * opensips-cp is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * opensips-cp is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

// Global configuration parameters used by more then one module
global $config;
if (!isset($config)) $config = new stdClass();


// The permissions parameter is also used by more the one module,
// when setting the modules permissions for a certain admin.
// This array has 2 values that will remain unchanged: read-only 
// and read-write.
$config->permissions = array("read-only","read-write","admin");
$config->lockout_failed_attempts = 10;
$config->lockout_block_time = 60;
$config->twoFactor = false;
$config->twoFactorDomain = "OpenSIPS CP"; // Can be set to null for automatic fetching

// Casdoor (OIDC) authentication: set auth_mode to "casdoor" to enable SSO,
// any other value keeps the built-in local login form.
$config->auth_mode = getenv('OCP_AUTH_MODE') ?: "casdoor";

// Casdoor settings used when $config->auth_mode == "casdoor".
// The client secret is NOT stored in git: it is read from the CASDOOR_CLIENT_SECRET
// environment variable (set in docker-compose / secret store).
$config->casdoor_endpoint       = getenv('CASDOOR_ENDPOINT')       ?: "";
$config->casdoor_client_id      = getenv('CASDOOR_CLIENT_ID')      ?: "";
$config->casdoor_client_secret  = getenv('CASDOOR_CLIENT_SECRET')  ?: "";
$config->casdoor_organization   = getenv('CASDOOR_ORGANIZATION')   ?: "";
$config->casdoor_application    = getenv('CASDOOR_APPLICATION')    ?: "";
$config->casdoor_redirect_uri   = getenv('CASDOOR_REDIRECT_URI')   ?: "";
$config->casdoor_scope          = getenv('CASDOOR_SCOPE')          ?: "openid profile email";
$config->casdoor_username_claim = getenv('CASDOOR_USERNAME_CLAIM') ?: "preferred_username";
$config->casdoor_cafile         = '/etc/ssl/certs/ca-certificates.crt';

// Password can be saved in plain text mode by setting 
// $config->admin_passwd_mode to 0 or chyphered mode, by setting it to 1
$config->admin_passwd_mode=1;

?>
