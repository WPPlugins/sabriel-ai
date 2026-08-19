<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Sabriel_Module {

	abstract public function get_id();

	abstract public function register_hooks();
}
