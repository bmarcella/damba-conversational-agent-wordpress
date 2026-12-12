<?php
// Pure classes only: no WordPress is loaded. DAMBA_CA_TESTS opens the files' access guard.
define( 'DAMBA_CA_TESTS', true );
foreach ( array( 'url-tools', 'settings-map', 'routes', 'token-store' ) as $f ) {
	require_once dirname( __DIR__ ) . '/includes/class-' . $f . '.php';
}
