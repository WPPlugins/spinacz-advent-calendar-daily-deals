<?php

defined( 'ABSPATH' ) || exit;
/**
 * Pro through Freemius. One code base: the Pro module (includes/pro__premium_only/) and the code
 * that loads it sit where Freemius strips them from the free build on WordPress.org, so the free
 * plugin holds no locked feature, only a link to the Pro page.
 */
final class Syntropic_Advent_Billing {
    const SDK = 'vendor/freemius/start.php';

    /** @var Freemius|null */
    private static $freemius = null;

    public static function configured() {
        return '' !== (string) SYNTROPIC_ADVENT_FREEMIUS_ID && '' !== (string) SYNTROPIC_ADVENT_FREEMIUS_PUBLIC_KEY && is_readable( SYNTROPIC_ADVENT_DIR . self::SDK );
    }

    public static function boot() {
        if ( null !== self::$freemius || !self::configured() ) {
            return;
        }
        require_once SYNTROPIC_ADVENT_DIR . self::SDK;
        if ( !function_exists( 'fs_dynamic_init' ) ) {
            return;
        }
        self::$freemius = fs_dynamic_init( array(
            'id'               => (string) SYNTROPIC_ADVENT_FREEMIUS_ID,
            'slug'             => SYNTROPIC_ADVENT_SLUG,
            'type'             => 'plugin',
            'public_key'       => (string) SYNTROPIC_ADVENT_FREEMIUS_PUBLIC_KEY,
            'is_premium'       => false,
            'premium_suffix'   => 'Pro',
            'has_addons'       => false,
            'has_paid_plans'   => true,
            'is_org_compliant' => true,
            'menu'             => array(
                'slug'    => SYNTROPIC_ADVENT_SLUG,
                'parent'  => array(
                    'slug' => 'woocommerce',
                ),
                'support' => false,
                'contact' => false,
            ),
            'is_live'          => true,
        ) );
        self::$freemius->add_action( 'after_uninstall', array('Syntropic_Advent_Plugin', 'uninstall') );
        do_action( 'syntropic_advent_freemius_loaded' );
    }

    /** @return Freemius|null */
    public static function freemius() {
        return self::$freemius;
    }

    /** The Pro module, when this copy is Pro and licensed; Freemius removes it from the free version. */
    public static function pro( Syntropic_Advent_Store $store ) {
        $pro = null;
        if ( self::$freemius ) {
        }
        return $pro;
    }

    /** Where the merchant buys or manages Pro, or null without Freemius. */
    public static function upgrade_url() {
        return ( self::$freemius ? self::$freemius->get_upgrade_url() : null );
    }

}
