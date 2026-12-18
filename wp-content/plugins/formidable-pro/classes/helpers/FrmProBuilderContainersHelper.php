<?php

if ( ! defined( 'ABSPATH' ) ) {
	die( 'You are not allowed to call this page directly.' );
}

/**
 * Section builder integration with optional Lite extension points.
 *
 * @since 7.1
 */
class FrmProBuilderContainersHelper {
	/**
	 * @since 7.1
	 *
	 * @param FrmFieldGridHelper|null $helper The selected grid provider.
	 *
	 * @return FrmFieldGridHelper
	 */
	public static function grid_helper( $helper ) {
		return $helper instanceof FrmFieldGridHelper ? $helper : new FrmProFieldGridHelper();
	}

	/**
	 * Get the registered containers with default closing and parent types.
	 *
	 * @since 7.1
	 *
	 * @return array
	 */
	public static function get_containers() {
		/**
		 * Filters builder containers, keyed by opening field type.
		 *
		 * A container nested in another container must close with its own field type.
		 * When its `end` matches the `end` of a permitted parent container, the first
		 * closing field would end both, so the container is skipped with a
		 * _doing_it_wrong() notice. `end` defaults to `end_divider`, which means any
		 * container allowed inside a section must set its own `end`.
		 *
		 * @since 7.1
		 *
		 * @param array $containers Closing field type and permitted parent types for each container.
		 */
		$containers = apply_filters(
			'frm_builder_containers',
			array(
				'divider' => array(
					'end'     => 'end_divider',
					'parents' => array( '' ),
				),
			)
		);

		foreach ( $containers as $type => $container ) {
			$containers[ $type ]['end']     = $container['end'] ?? 'end_divider';
			$containers[ $type ]['parents'] = $container['parents'] ?? array( '' );
		}

		return self::remove_ambiguous_containers( $containers );
	}

	/**
	 * Removes add-on containers that close with the same field type as a container they nest with.
	 *
	 * Sections always stay registered, so when a section is allowed inside an add-on
	 * container that ends with `end_divider`, the add-on container is the one removed.
	 *
	 * @since 7.1
	 *
	 * @param array $containers Closing field type and permitted parent types for each container.
	 *
	 * @return array
	 */
	private static function remove_ambiguous_containers( $containers ) {
		static $reported = array();

		foreach ( $containers as $type => $container ) {
			foreach ( (array) $container['parents'] as $parent ) {
				if ( '' === $parent || $parent === $type || ! isset( $containers[ $type ], $containers[ $parent ] ) || $containers[ $parent ]['end'] !== $container['end'] ) {
					continue;
				}

				$removed = 'divider' === $type ? $parent : $type;

				if ( ! isset( $reported[ $removed ] ) ) {
					$reported[ $removed ] = true;
					_doing_it_wrong(
						__METHOD__,
						esc_html(
							sprintf(
								'The "%1$s" builder container is ignored because it closes with "%2$s", the same field type as the "%3$s" container it nests with. ' .
								'Set a unique "end" type in the frm_builder_containers filter.',
								$removed,
								$container['end'],
								'divider' === $type ? $type : $parent
							)
						),
						'7.1'
					);
				}

				unset( $containers[ $removed ] );

				if ( $removed === $type ) {
					break;
				}
			}
		}

		return $containers;
	}
}
