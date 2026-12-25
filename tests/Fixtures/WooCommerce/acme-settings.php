<?php declare( strict_types=1 );
/**
 * Registers the request spec's settings tab and its settings section.
 *
 * A field's validate and render may name a behavior RecordedDefinition::with_behaviors() lists, which records what it receives in the request's outcome. The spec may also contribute fields to a section through WooCommerce's settings filter.
 *
 * @package Acme
 */

use Tiparna\Framework\Tests\Integration\Support\RecordedDefinition;
use Tiparna\Framework\WooCommerce\Setting\SettingsSection;
use Tiparna\Framework\WooCommerce\Setting\SettingsTab;

require_once dirname( __DIR__, 3 ) . '/vendor/autoload.php';

if ( isset( $spec['tab'] ) ) {
	new SettingsTab(
		$spec['tab']['id'],
		new RecordedDefinition(
			static fn ( string $tab_id, string $section_id, string $part = 'fields' ): array => match ( $part ) {
				'tab'   => array(
					'label'    => $spec['tab']['label'],
					'sections' => array_map( static fn ( array $section ): string => $section['label'], $spec['tab']['sections'] ),
				),
				default => RecordedDefinition::with_behaviors( $spec['tab']['sections'][ $section_id ]['fields'] ),
			}
		)
	)->register_hooks();
}

if ( isset( $spec['section'] ) ) {
	new SettingsSection(
		$spec['section']['id'],
		$spec['section']['tab'],
		new RecordedDefinition(
			static fn ( string $tab_id, string $section_id, string $part = 'fields' ): array => match ( $part ) {
				'section' => array( 'label' => $spec['section']['label'] ),
				default   => RecordedDefinition::with_behaviors( $spec['section']['fields'] ),
			}
		)
	)->register_hooks();
}

if ( isset( $spec['contributed'] ) ) {
	add_filter(
		"woocommerce_get_settings_{$spec['contributed']['tab']}",
		static fn ( array $settings, mixed $section_id ): array => $spec['contributed']['section'] === $section_id ? array_merge( $settings, RecordedDefinition::with_behaviors( $spec['contributed']['fields'] ) ) : $settings,
		10,
		2
	);
}
