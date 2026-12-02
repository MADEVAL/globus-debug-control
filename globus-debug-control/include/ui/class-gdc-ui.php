<?php
/**
 * Reusable admin UI fragments for the GLOBUS design system.
 *
 * Templates stay readable: escaping and markup live here.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup helpers for the plugin admin screens.
 */
final class GDC_UI {

	/**
	 * Renders the inline SVG sprite once per page.
	 */
	public static function sprite(): void {
		$renderer = require GDC_INCLUDES . '/ui/icons-sprite.php';

		if ( is_callable( $renderer ) ) {
			$renderer();
		}
	}

	/**
	 * Returns the Overview screen URL, optionally with extra query arguments.
	 *
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function page_url( array $args = array() ): string {
		return self::module_url( 'overview', $args );
	}

	/**
	 * Returns the URL of a module screen.
	 *
	 * Modules share one admin page; the module id travels in the `tab` query
	 * argument so the WordPress menu stays a single item.
	 *
	 * @param string               $module Module id.
	 * @param array<string, mixed> $args   Extra query arguments.
	 * @return string
	 */
	public static function module_url( string $module, array $args = array() ): string {
		$modules = self::modules();
		$module  = isset( $modules[ $module ] ) ? $module : 'overview';
		$query   = array( 'page' => 'globus-debug-control' );

		if ( 'overview' !== $module ) {
			$query['tab'] = $module;
		}

		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Returns the admin page slug of a module.
	 *
	 * @param string $module Module id.
	 * @return string
	 */
	public static function module_slug( string $module ): string {
		$modules = self::modules();

		return isset( $modules[ $module ] ) ? (string) $modules[ $module ]['slug'] : 'globus-debug-control';
	}

	/**
	 * Maps an admin page slug back to a module id.
	 *
	 * Kept for legacy URLs such as `?page=gdc-log`.
	 *
	 * @param string $page Admin page slug.
	 * @return string
	 */
	public static function module_from_page( string $page ): string {
		$module = self::module_from_slug( $page );

		return '' !== $module ? $module : 'overview';
	}

	/**
	 * Returns the module id for a registered module slug.
	 *
	 * @param string $slug Admin page slug.
	 * @return string Module id, or an empty string when unknown.
	 */
	public static function module_from_slug( string $slug ): string {
		foreach ( self::modules() as $id => $module ) {
			if ( (string) $module['slug'] === $slug ) {
				return (string) $id;
			}
		}

		return '';
	}

	/**
	 * Returns the module currently rendered on the shared admin page.
	 *
	 * @return string
	 */
	public static function current_module(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'globus-debug-control';

		if ( 'globus-debug-control' === $page ) {
			$modules = self::modules();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection.
			$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';

			return isset( $modules[ $tab ] ) ? $tab : 'overview';
		}

		return self::module_from_page( $page );
	}

	/**
	 * Module registry: one source for tabs, sidebar nav and search.
	 *
	 * @return array<string, array{label: string, desc: string, icon: string, group: string, slug: string}>
	 */
	public static function modules(): array {
		return array(
			'overview'   => array(
				'label' => __( 'Overview', 'globus-debug-control' ),
				'desc'  => __( 'Debug readiness, log and diagnostics at a glance.', 'globus-debug-control' ),
				'icon'  => 'gauge',
				'group' => 'overview',
				'slug'  => 'globus-debug-control',
			),
			'settings'   => array(
				'label' => __( 'Settings', 'globus-debug-control' ),
				'desc'  => __( 'Filter PHP errors, control display and logging.', 'globus-debug-control' ),
				'icon'  => 'gear',
				'group' => 'control',
				'slug'  => 'gdc-settings',
			),
			'wpcfg'      => array(
				'label' => __( 'WP_DEBUG', 'globus-debug-control' ),
				'desc'  => __( 'Toggle wp-config.php constants without editing files.', 'globus-debug-control' ),
				'icon'  => 'debug',
				'group' => 'control',
				'slug'  => 'gdc-wp-debug',
			),
			'log'        => array(
				'label' => __( 'Error Log', 'globus-debug-control' ),
				'desc'  => __( 'Read, search and clear the PHP error log.', 'globus-debug-control' ),
				'icon'  => 'code',
				'group' => 'diagnostics',
				'slug'  => 'gdc-log',
			),
			'cron'       => array(
				'label' => __( 'Cron Tasks', 'globus-debug-control' ),
				'desc'  => __( 'Inspect scheduled events and remove orphaned hooks.', 'globus-debug-control' ),
				'icon'  => 'clock',
				'group' => 'diagnostics',
				'slug'  => 'gdc-cron',
			),
			'transients' => array(
				'label' => __( 'Transients', 'globus-debug-control' ),
				'desc'  => __( 'List stored transients and purge expired rows.', 'globus-debug-control' ),
				'icon'  => 'transient',
				'group' => 'diagnostics',
				'slug'  => 'gdc-transients',
			),
			'autoloaded' => array(
				'label' => __( 'Autoloaded Options', 'globus-debug-control' ),
				'desc'  => __( 'Find options that inflate every page load.', 'globus-debug-control' ),
				'icon'  => 'database',
				'group' => 'diagnostics',
				'slug'  => 'gdc-autoloaded',
			),
			'http'       => array(
				'label' => __( 'HTTP Log', 'globus-debug-control' ),
				'desc'  => __( 'Review outgoing HTTP API requests and failures.', 'globus-debug-control' ),
				'icon'  => 'globe',
				'group' => 'diagnostics',
				'slug'  => 'gdc-http',
			),
			'constants'  => array(
				'label' => __( 'Constants', 'globus-debug-control' ),
				'desc'  => __( 'Read-only list of defined PHP constants with masked secrets. Debug constants are edited on the WP_DEBUG screen.', 'globus-debug-control' ),
				'icon'  => 'list',
				'group' => 'diagnostics',
				'slug'  => 'gdc-constants',
			),
		);
	}

	/**
	 * Sidebar navigation groups for the current tab.
	 *
	 * @param string $current Active module id.
	 * @return array<int, array{title: string, items: array<int, array{id: string, label: string, icon: string, url: string, active: bool}>}>
	 */
	public static function nav( string $current ): array {
		$groups = array(
			'overview'    => array(
				'title' => '',
				'items' => array(),
			),
			'control'     => array(
				'title' => __( 'Control', 'globus-debug-control' ),
				'items' => array(),
			),
			'diagnostics' => array(
				'title' => __( 'Diagnostics', 'globus-debug-control' ),
				'items' => array(),
			),
		);

		foreach ( self::modules() as $id => $module ) {
			if ( ! isset( $groups[ $module['group'] ] ) ) {
				continue;
			}

			$groups[ $module['group'] ]['items'][] = array(
				'id'     => $id,
				'label'  => $module['label'],
				'icon'   => $module['icon'],
				'url'    => self::module_url( $id ),
				'active' => $id === $current,
			);
		}

		return array_values( $groups );
	}

	/**
	 * Search index for the command palette.
	 *
	 * @return array<int, array{t: string, g: string, i: string, u: string, k: string}>
	 */
	public static function search_index(): array {
		$index = array();
		$nav   = self::nav( '' );

		foreach ( $nav as $group ) {
			foreach ( $group['items'] as $item ) {
				$index[] = array(
					't' => $item['label'],
					'g' => '' !== (string) $group['title'] ? (string) $group['title'] : (string) $item['label'],
					'i' => $item['icon'],
					'u' => $item['url'],
					'k' => strtolower( $item['id'] ),
				);
			}
		}

		$anchors = array(
			'gdc-setting-enabled'   => array( __( 'Enable plugin', 'globus-debug-control' ), 'bolt' ),
			'gdc-setting-filtering' => array( __( 'Error type filtering', 'globus-debug-control' ), 'sliders' ),
			'gdc-setting-display'   => array( __( 'display_errors mode', 'globus-debug-control' ), 'eye' ),
			'gdc-setting-logging'   => array( __( 'Error logging', 'globus-debug-control' ), 'doc' ),
			'gdc-setting-logpath'   => array( __( 'Log file path', 'globus-debug-control' ), 'path' ),
			'gdc-setting-logsize'   => array( __( 'Maximum log size', 'globus-debug-control' ), 'memory' ),
			'gdc-setting-bodyclass' => array( __( 'php-error body class', 'globus-debug-control' ), 'code' ),
			'gdc-setting-api'       => array( __( 'API contexts', 'globus-debug-control' ), 'server' ),
			'gdc-setting-mu'        => array( __( 'Early error interception', 'globus-debug-control' ), 'bolt' ),
		);

		foreach ( $anchors as $anchor => $meta ) {
			$index[] = array(
				't' => $meta[0],
				'g' => __( 'Settings', 'globus-debug-control' ),
				'i' => $meta[1],
				'u' => self::module_url( 'settings' ) . '#' . $anchor,
				'k' => '',
			);
		}

		$overview_anchors = array(
			'gdc-health'     => array( __( 'Debug readiness', 'globus-debug-control' ), 'gauge' ),
			'gdc-systeminfo' => array( __( 'System information', 'globus-debug-control' ), 'system' ),
		);

		foreach ( $overview_anchors as $anchor => $meta ) {
			$index[] = array(
				't' => $meta[0],
				'g' => __( 'Overview', 'globus-debug-control' ),
				'i' => $meta[1],
				'u' => self::page_url() . '#' . $anchor,
				'k' => '',
			);
		}

		return $index;
	}

	/**
	 * SVG sprite icon.
	 *
	 * @param string $name        Icon name, without the gdc-i- prefix.
	 * @param string $extra_class Extra class, e.g. gdc-ico--md.
	 * @return string
	 */
	public static function icon( string $name, string $extra_class = 'gdc-ico--sm' ): string {
		$name = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $name );

		return '<svg class="gdc-ico ' . esc_attr( $extra_class ) . '" aria-hidden="true" focusable="false"><use href="#gdc-i-' . esc_attr( $name ) . '"></use></svg>';
	}

	/**
	 * Escaped translated text.
	 *
	 * @param string $text Source string.
	 * @return string
	 */
	public static function te( string $text ): string {
		return esc_html( $text );
	}

	/**
	 * Header chip for the current WP_DEBUG state.
	 *
	 * WP_DEBUG on is the plugin's working mode, so it is green. Off is a
	 * neutral grey state, not an error. The chip links to the WP_DEBUG screen.
	 *
	 * @param bool   $on  Whether WP_DEBUG is enabled.
	 * @param string $url Optional WP_DEBUG screen URL.
	 * @return string
	 */
	public static function wp_debug_chip( bool $on, string $url = '' ): string {
		$label = $on ? 'WP_DEBUG ON' : 'WP_DEBUG OFF';
		$class = $on ? 'gdc-chip--green' : 'gdc-chip--neutral';
		$dot   = $on ? '' : 'gdc-dot--grey';
		$title = $on
			? __( 'WP_DEBUG is on: PHP reports errors. Open the WP_DEBUG screen.', 'globus-debug-control' )
			: __( 'WP_DEBUG is off: PHP does not report errors. Open the WP_DEBUG screen.', 'globus-debug-control' );

		$inner = '<span class="gdc-dot ' . esc_attr( $dot ) . '"></span>' . esc_html( $label );
		$attr  = ' class="gdc-chip ' . esc_attr( $class ) . ( '' !== $url ? ' gdc-chip--link' : '' ) . '" title="' . esc_attr( $title ) . '"';

		if ( '' !== $url ) {
			return '<a' . $attr . ' href="' . esc_url( $url ) . '">' . $inner . '</a>';
		}

		return '<span' . $attr . '>' . $inner . '</span>';
	}

	/**
	 * Status chip.
	 *
	 * @param bool   $on        State.
	 * @param string $on_label  Label when on.
	 * @param string $off_label Label when off.
	 * @return string
	 */
	public static function status_chip( bool $on, string $on_label = '', string $off_label = '' ): string {
		$on_label  = '' !== $on_label ? $on_label : __( 'On', 'globus-debug-control' );
		$off_label = '' !== $off_label ? $off_label : __( 'Off', 'globus-debug-control' );

		return '<span class="gdc-chip ' . ( $on ? 'gdc-chip--green' : 'gdc-chip--amber' ) . '">'
			. '<span class="gdc-dot ' . ( $on ? '' : 'gdc-dot--amber' ) . '"></span>'
			. esc_html( $on ? $on_label : $off_label )
			. '</span>';
	}

	/**
	 * Chip with a colour variant.
	 *
	 * @param string $text    Text.
	 * @param string $variant green|amber|red|blue.
	 * @return string
	 */
	public static function chip( string $text, string $variant = 'blue' ): string {
		$allowed = array( 'green', 'amber', 'red', 'blue' );
		$variant = in_array( $variant, $allowed, true ) ? $variant : 'blue';

		return '<span class="gdc-chip gdc-chip--' . esc_attr( $variant ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Alert block.
	 *
	 * @param string $html    Escaped inner HTML.
	 * @param string $variant success|info|warning|danger.
	 * @return string
	 */
	public static function alert( string $html, string $variant = 'info' ): string {
		$allowed = array( 'success', 'info', 'warning', 'danger' );
		$variant = in_array( $variant, $allowed, true ) ? $variant : 'info';

		return '<div class="gdc-alert gdc-alert--' . esc_attr( $variant ) . '" role="status">' . $html . '</div>';
	}

	/**
	 * Inline help tooltip.
	 *
	 * @param string $text Tooltip text.
	 * @return string
	 */
	public static function help( string $text ): string {
		static $gdc_help_id = 0;
		++$gdc_help_id;

		$tip_id = 'gdc-help-tip-' . $gdc_help_id;

		return '<span class="gdc-help"><button type="button" class="gdc-help-q" aria-label="'
			. esc_attr__( 'Help', 'globus-debug-control' ) . '" aria-describedby="' . esc_attr( $tip_id ) . '">?</button>'
			. '<span class="gdc-help-tip" id="' . esc_attr( $tip_id ) . '" role="tooltip">' . esc_html( $text ) . '</span></span>';
	}

	/**
	 * Field label with an optional tooltip.
	 *
	 * @param string $label Label text.
	 * @param string $help  Tooltip text.
	 * @return string
	 */
	public static function field_label( string $label, string $help = '' ): string {
		return '<span class="gdc-field-label"><span>' . esc_html( $label ) . '</span>'
			. ( '' !== $help ? self::help( $help ) : '' ) . '</span>';
	}

	/**
	 * Checkbox styled as a switch.
	 *
	 * @param string $name     Input name.
	 * @param bool   $checked  Checked state.
	 * @param string $id       Element id.
	 * @param string $color    '', green or amber.
	 * @param bool   $disabled Disabled state.
	 * @param string $label    Accessible label.
	 * @return string
	 */
	public static function switch_control( string $name, bool $checked, string $id = '', string $color = '', bool $disabled = false, string $label = '' ): string {
		$classes = 'gdc-switch' . ( '' !== $color ? ' gdc-switch--' . $color : '' );
		$id      = '' !== $id ? $id : 'gdc-sw-' . (string) preg_replace( '/[^a-z0-9]+/i', '-', $name );

		$html  = '<label class="' . esc_attr( $classes ) . '">';
		$html .= '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"'
			. checked( $checked, true, false ) . disabled( $disabled, true, false )
			. ' aria-label="' . esc_attr( $label ) . '" />';
		$html .= '<span class="gdc-switch-track"></span>';
		$html .= '</label>';

		return $html;
	}

	/**
	 * Full settings row with a switch on the right.
	 *
	 * @param string               $name     Input name.
	 * @param bool                 $checked  Checked state.
	 * @param string               $label    Row label.
	 * @param string               $desc     Row description.
	 * @param array<string, mixed> $opts Optional: id, color, disabled, help, value_label.
	 * @return string
	 */
	public static function switch_row( string $name, bool $checked, string $label, string $desc = '', array $opts = array() ): string {
		$id    = isset( $opts['id'] ) ? (string) $opts['id'] : '';
		$color = isset( $opts['color'] ) ? (string) $opts['color'] : '';
		$dis   = ! empty( $opts['disabled'] );
		$help  = isset( $opts['help'] ) ? (string) $opts['help'] : '';
		$value = isset( $opts['value_label'] ) ? (string) $opts['value_label'] : '';

		$html  = '<div class="gdc-togglerow">';
		$html .= '<div class="gdc-togglerow-main">';
		$html .= '<div class="gdc-togglerow-label">' . esc_html( $label ) . ( '' !== $help ? ' ' . self::help( $help ) : '' ) . '</div>';
		if ( '' !== $desc ) {
			$html .= '<div class="gdc-togglerow-desc">' . esc_html( $desc ) . '</div>';
		}
		$html .= '</div>';
		if ( '' !== $value ) {
			$html .= '<span class="gdc-fs-xs ' . ( $checked ? 'gdc-tx-green' : 'gdc-dim' ) . '">' . esc_html( $value ) . '</span>';
		}
		$html .= self::switch_control( $name, $checked, $id, $color, $dis, $label );
		$html .= '</div>';

		return $html;
	}

	/**
	 * Prominent quick-action card used on the Overview screen.
	 *
	 * @param string $url   Destination URL.
	 * @param string $icon  Icon name without the gdc-i- prefix.
	 * @param string $title Card title.
	 * @param string $desc  Short description.
	 * @return string
	 */
	public static function action_card( string $url, string $icon, string $title, string $desc = '' ): string {
		$html  = '<a class="gdc-quick" href="' . esc_url( $url ) . '">';
		$html .= '<span class="gdc-quick-ic">' . self::icon( $icon, 'gdc-ico--md' ) . '</span>';
		$html .= '<span class="gdc-quick-body"><span class="gdc-quick-title">' . esc_html( $title ) . '</span>';
		if ( '' !== $desc ) {
			$html .= '<span class="gdc-quick-desc">' . esc_html( $desc ) . '</span>';
		}
		$html .= '</span>' . self::icon( 'arrowR', 'gdc-ico--xs gdc-quick-arrow' ) . '</a>';

		return $html;
	}

	/**
	 * Empty state block.
	 *
	 * @param string $text Message.
	 * @param string $icon Icon name.
	 * @return string
	 */
	public static function empty_state( string $text, string $icon = 'search' ): string {
		return '<div class="gdc-empty">' . self::icon( $icon, 'gdc-ico--lg' ) . '<span>' . esc_html( $text ) . '</span></div>';
	}

	/**
	 * Key/value row.
	 *
	 * @param string $label    Label.
	 * @param string $value    Pre-escaped value HTML.
	 * @param bool   $mono     Use monospace for the value.
	 * @return string
	 */
	public static function kv( string $label, string $value, bool $mono = false ): string {
		return '<div class="gdc-kv"><span class="gdc-muted">' . esc_html( $label ) . '</span>'
			. '<b class="' . ( $mono ? 'gdc-mono' : '' ) . '">' . $value . '</b></div>';
	}

	/**
	 * Boolean value rendered as a dot plus label.
	 *
	 * @param bool   $on    State.
	 * @param string $label Optional label override.
	 * @return string
	 */
	public static function bool_text( bool $on, string $label = '' ): string {
		if ( '' === $label ) {
			$label = $on ? __( 'Enabled', 'globus-debug-control' ) : __( 'Disabled', 'globus-debug-control' );
		}

		return '<span class="' . ( $on ? 'gdc-tx-green' : 'gdc-dim' ) . '">'
			. '<span class="gdc-dot ' . ( $on ? '' : 'gdc-dot--grey' ) . '"></span> '
			. esc_html( $label ) . '</span>';
	}

	/**
	 * Returns the gauge colour class for a 0-100 score.
	 *
	 * Lives in GDC_UI so the gauge does not depend on GDC_Overview.
	 *
	 * @param int $score 0-100.
	 * @return string
	 */
	public static function score_color( int $score ): string {
		if ( $score >= 90 ) {
			return 'gdc-gauge--secure';
		}
		if ( $score >= 70 ) {
			return 'gdc-gauge--strong';
		}
		if ( $score >= 50 ) {
			return 'gdc-gauge--moderate';
		}
		if ( $score >= 30 ) {
			return 'gdc-gauge--weak';
		}

		return 'gdc-gauge--critical';
	}

	/**
	 * Returns the score caption for a 0-100 score.
	 *
	 * The score measures debug readiness, not site security or uptime.
	 *
	 * @param int $score 0-100.
	 * @return string
	 */
	public static function score_label( int $score ): string {
		if ( $score >= 90 ) {
			return __( 'Ready', 'globus-debug-control' );
		}
		if ( $score >= 70 ) {
			return __( 'Almost ready', 'globus-debug-control' );
		}
		if ( $score >= 50 ) {
			return __( 'Needs work', 'globus-debug-control' );
		}
		if ( $score >= 30 ) {
			return __( 'Incomplete', 'globus-debug-control' );
		}

		return __( 'Not set', 'globus-debug-control' );
	}

	/**
	 * Conic-gradient score gauge.
	 *
	 * @param int    $score 0-100.
	 * @param string $label Caption under the number.
	 * @return string
	 */
	public static function gauge( int $score, string $label ): string {
		$score = max( 0, min( 100, $score ) );
		$color = self::score_color( $score );

		return '<div class="gdc-gauge ' . esc_attr( $color ) . '" style="background: conic-gradient(var(--gdc-gauge-color) 0 ' . $score . '%, var(--gdc-s3) ' . $score . '% 100%);">'
			. '<div class="gdc-gauge-inner"><span class="gdc-gauge-n">' . $score . '%</span>'
			. '<span class="gdc-gauge-lbl">' . esc_html( $label ) . '</span></div></div>';
	}

	/**
	 * Checklist row used by the Overview health card.
	 *
	 * @param array<string, mixed> $item Item with state, label, hint and link.
	 * @return string
	 */
	public static function checklist_item( array $item ): string {
		$state = isset( $item['state'] ) ? (string) $item['state'] : 'off';
		$label = isset( $item['label'] ) ? (string) $item['label'] : '';
		$hint  = isset( $item['hint'] ) ? (string) $item['hint'] : '';
		$link  = isset( $item['link'] ) ? (string) $item['link'] : '';

		$classes = 'gdc-status gdc-status--' . ( 'ok' === $state ? 'ok' : ( 'warn' === $state ? 'warn' : 'off' ) );
		$icon    = 'ok' === $state ? 'check' : ( 'warn' === $state ? 'warning' : 'x' );

		$inner  = '<span class="gdc-status-ic">' . self::icon( $icon ) . '</span>';
		$inner .= '<span class="gdc-status-label">' . esc_html( $label );

		if ( '' !== $hint ) {
			$inner .= '<span class="gdc-dim gdc-fs-2xs" style="display:block;">' . esc_html( $hint ) . '</span>';
		}

		$inner .= '</span>';

		if ( '' !== $link ) {
			$inner .= self::icon( 'arrowR', 'gdc-ico--xs gdc-ml-auto' );

			return '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $link ) . '">' . $inner . '</a>';
		}

		return '<div class="' . esc_attr( $classes ) . '">' . $inner . '</div>';
	}
}
