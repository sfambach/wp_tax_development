<?php declare(strict_types=1);

/**
 * Plugin Name:       Taxmod Development
 * Description:       Development for the Taxonomy Modeller: projects with their type, steps, test plans and texts, and the post generated from a project.
 * Version: 0.0.13
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Stefan Fambach (SteFam), Claude (Anthropic AI)
 * License:           PolyForm-Noncommercial-1.0.0
 * License URI:       https://polyformproject.org/licenses/noncommercial/1.0.0
 * Text Domain:       taxmod-development
 * GitHub Plugin URI: sfambach/wp_tax_development
 * Primary Branch:    main
 */

if (! defined('ABSPATH')) {
    exit;
}

add_action('plugins_loaded', static fn () => load_plugin_textdomain('taxmod-development', false, dirname(plugin_basename(__FILE__)) . '/languages'), 0);

define('TAXMOD_DEVELOPMENT_VERSION', '0.0.13');

$taxmodDevelopmentAutoloader = __DIR__ . '/vendor/autoload.php';

if (! is_readable($taxmodDevelopmentAutoloader)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>' . esc_html__('Taxmod Development: vendor/autoload.php is missing — please install the release package.', 'taxmod-development') . '</p></div>';
    });

    return;
}

require $taxmodDevelopmentAutoloader;

(new TaxmodDevelopment\WordPress\Plugin())->boot();
