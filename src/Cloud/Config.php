<?php
/**
 * File: Loader.php
 *
 * @since      1.0.0
 * @package    Cloud
 * @author     BoldGrid <support@boldgrid.com>
 * @link       https://boldgrid.com
 */

namespace Cloud;

/**
 * Class: Loader
 *
 * Load the authentication.
 *
 * @since      1.0.0
 */
class Config {

    /**
     * Loader configurations.
     * @var array
     */
    protected $configs;

    public function __construct() {
        $configs = require __DIR__ . '/config/global.php';
        $localConfig = file_exists(  __DIR__ . '/config/local.php' ) ? include __DIR__ . '/config/local.php' : [];
        $this->configs = array_merge( $configs, $localConfig );
    }

    public function get($key) {
        return ! empty($this->configs[$key]) ? $this->configs[$key] : null;
    }
}
