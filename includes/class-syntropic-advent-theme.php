<?php

defined( 'ABSPATH' ) || exit;

/**
 * The look of the calendar and of its button as data, never markup: the widget draws everything
 * with its own components. Colors are `#rrggbb` only; fonts, icons, decorations and animations
 * are names from fixed lists; texts are plain text. The schema is the one of the Shoper app
 * (shoper-kalendarz-adwentowy, theme.py), so both widgets read the same document.
 *
 * `validate` refuses an unknown or missing field and a value outside its list, cuts texts to
 * their length, keeps numbers in range and darkens or lightens a text color that would be hard
 * to read on its background.
 */
final class Syntropic_Advent_Theme {
	const MAX_LIGHT_COLORS = 6;
	const DEFAULT_SKIN     = 'classic';
	const FONTS            = array( 'system', 'serif', 'elegant', 'rounded', 'playful' );
	const ICONS            = array( 'gift', 'tree', 'star', 'calendar' );

	/**
	 * (text color, background, minimum WCAG contrast). The first color is the one corrected;
	 * backgrounds that are checked themselves come before the text drawn on them.
	 */
	const CONTRAST = array(
		array( 'colors.text', 'colors.surface', 4.5 ),
		array( 'colors.muted', 'colors.surface', 4.5 ),
		// The discount of the day is large accent text on the sheet.
		array( 'colors.accent', 'colors.surface', 3.0 ),
		array( 'colors.accentText', 'colors.accent', 4.5 ),
		array( 'colors.windowText', 'colors.window', 4.5 ),
		array( 'colors.todayText', 'colors.today', 4.5 ),
		array( 'button.foreground', 'button.background', 4.5 ),
	);
	// Outline windows have no fill, so their number stands on the sheet.
	const OUTLINE_CONTRAST = array(
		array( 'colors.windowText', 'colors.surface', 4.5 ),
		array( 'colors.window', 'colors.windowText', 4.5 ),
	);

	public static function schema() {
		return array(
			'name'        => array( 'text', 40 ),
			'colors'      => array(
				'surface'    => array( 'color' ),
				'text'       => array( 'color' ),
				'muted'      => array( 'color' ),
				'accent'     => array( 'color' ),
				'accentText' => array( 'color' ),
				'gold'       => array( 'color' ),
				'window'     => array( 'color' ),
				'windowText' => array( 'color' ),
				'today'      => array( 'color' ),
				'todayText'  => array( 'color' ),
			),
			'font'        => array( 'choice', self::FONTS ),
			'decorations' => array(
				'lights'  => array(
					'enabled'   => array( 'flag' ),
					'colors'    => array( 'colors' ),
					'size'      => array( 'choice', array( 'small', 'medium', 'large' ) ),
					'animation' => array( 'choice', array( 'twinkle', 'chase', 'steady' ) ),
				),
				'snow'    => array(
					'enabled' => array( 'flag' ),
					'amount'  => array( 'number', 5, 60 ),
					'color'   => array( 'color' ),
				),
				'baubles' => array( 'flag' ),
				'stars'   => array( 'flag' ),
			),
			'windows'     => array(
				'shape'         => array( 'choice', array( 'rounded', 'square', 'circle' ) ),
				'style'         => array( 'choice', array( 'solid', 'outline', 'ribbon' ) ),
				'openAnimation' => array( 'choice', array( 'doors', 'flip', 'fade' ) ),
			),
			'texts'       => array(
				'title' => array( 'text', 40 ),
				'nudge' => array( 'text', 48 ),
			),
			'button'      => array(
				'icon'       => array( 'choice', self::ICONS ),
				'label'      => array( 'text', 24 ),
				'size'       => array( 'number', 48, 96 ),
				'position'   => array( 'choice', array( 'bottom-left', 'bottom-right', 'none' ) ),
				'shape'      => array( 'choice', array( 'pill', 'round' ) ),
				'animation'  => array( 'choice', array( 'none', 'glow', 'bounce', 'wiggle' ) ),
				'badge'      => array( 'choice', array( 'day', 'new', 'none' ) ),
				'background' => array( 'color' ),
				'foreground' => array( 'color' ),
			),
		);
	}

	/**
	 * The theme as the widget may use it, or a WP_Error naming the field that does not fit.
	 *
	 * @param mixed $raw A decoded theme.
	 * @return array{0: array, 1: string[]}|WP_Error The theme and the fields corrected for contrast.
	 */
	public static function validate( $raw ) {
		$checked = self::check( $raw, self::schema(), '' );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$fixed = self::fix_contrast( $checked );
		return array( $checked, $fixed );
	}

	/**
	 * A theme saved earlier: fields added to the schema since then take the default skin's values,
	 * and anything that no longer fits gives the default skin.
	 *
	 * @param mixed $raw The stored theme.
	 */
	public static function stored( $raw ) {
		$base = self::skins()[ self::DEFAULT_SKIN ]['theme'];
		if ( is_array( $raw ) ) {
			$base = self::merge( $base, $raw, self::schema() );
		}
		$valid = self::validate( $base );
		return is_wp_error( $valid ) ? self::skins()[ self::DEFAULT_SKIN ]['theme'] : $valid[0];
	}

	/**
	 * The id of the skin this theme is, its texts aside.
	 *
	 * @param array $theme A valid theme.
	 */
	public static function skin_of( array $theme ) {
		foreach ( self::skins() as $id => $skin ) {
			if ( self::without_texts( $skin['theme'] ) === self::without_texts( $theme ) ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * A skin's look with the merchant's own texts kept.
	 *
	 * @param string $skin_id A skin id.
	 * @param array  $current The theme in use.
	 */
	public static function with_skin( $skin_id, array $current ) {
		$skins = self::skins();
		if ( ! isset( $skins[ $skin_id ] ) ) {
			return null;
		}
		$theme                    = $skins[ $skin_id ]['theme'];
		$theme['texts']           = $current['texts'];
		$theme['button']['label'] = $current['button']['label'];
		$theme['button']['position'] = $current['button']['position'];
		return $theme;
	}

	private static function without_texts( array $theme ) {
		unset( $theme['texts'], $theme['button']['label'], $theme['button']['position'], $theme['name'] );
		return $theme;
	}

	private static function merge( array $base, array $raw, array $spec ) {
		foreach ( $spec as $key => $node ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			if ( self::is_group( $node ) ) {
				if ( is_array( $raw[ $key ] ) ) {
					$base[ $key ] = self::merge( $base[ $key ], $raw[ $key ], $node );
				}
			} else {
				$base[ $key ] = $raw[ $key ];
			}
		}
		return $base;
	}

	private static function is_group( array $node ) {
		return ! isset( $node[0] );
	}

	/**
	 * @param mixed  $value The value at `$path`.
	 * @param array  $node  Its schema node.
	 * @param string $path  Dotted path, for the error.
	 * @return mixed|WP_Error
	 */
	private static function check( $value, array $node, $path ) {
		if ( self::is_group( $node ) ) {
			if ( ! is_array( $value ) || ( array() !== $value && array_keys( $value ) === range( 0, count( $value ) - 1 ) ) ) {
				return self::error( $path, 'expected an object' );
			}
			$unknown = array_diff( array_map( 'strval', array_keys( $value ) ), array_keys( $node ) );
			if ( $unknown ) {
				return self::error( self::join( $path, reset( $unknown ) ), 'unknown field' );
			}
			$result = array();
			foreach ( $node as $key => $child ) {
				if ( ! array_key_exists( $key, $value ) ) {
					return self::error( self::join( $path, $key ), 'missing' );
				}
				$checked = self::check( $value[ $key ], $child, self::join( $path, $key ) );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$result[ $key ] = $checked;
			}
			return $result;
		}
		switch ( $node[0] ) {
			case 'color':
				if ( ! is_string( $value ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
					return self::error( $path, 'expected a color #rrggbb' );
				}
				return strtolower( $value );
			case 'choice':
				if ( ! is_string( $value ) || ! in_array( $value, $node[1], true ) ) {
					return self::error( $path, 'expected one of ' . implode( ', ', $node[1] ) );
				}
				return $value;
			case 'text':
				if ( ! is_string( $value ) ) {
					return self::error( $path, 'expected text' );
				}
				return trim( self::cut( self::plain( $value ), $node[1] ) );
			case 'number':
				if ( is_bool( $value ) || ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
					return self::error( $path, 'expected a number' );
				}
				return (int) min( max( (int) round( (float) $value ), $node[1] ), $node[2] );
			case 'flag':
				if ( ! is_bool( $value ) ) {
					return self::error( $path, 'expected true or false' );
				}
				return $value;
			default: // A list of 1 to MAX_LIGHT_COLORS colors; longer lists are cut.
				if ( ! is_array( $value ) || array() === $value ) {
					return self::error( $path, 'expected a list of colors' );
				}
				$colors = array();
				foreach ( array_values( $value ) as $i => $item ) {
					$color = self::check( $item, array( 'color' ), $path . '[' . $i . ']' );
					if ( is_wp_error( $color ) ) {
						return $color;
					}
					$colors[] = $color;
				}
				return array_slice( $colors, 0, self::MAX_LIGHT_COLORS );
		}
	}

	/** One line of text: control and formatting characters dropped, whitespace collapsed. */
	private static function plain( $text ) {
		$text = (string) preg_replace( '/[\p{Cc}\p{Cf}\p{Co}\p{Cs}\p{Cn}]/u', ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	private static function cut( $text, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	private static function join( $path, $key ) {
		return '' === $path ? (string) $key : $path . '.' . $key;
	}

	private static function error( $path, $message ) {
		return new WP_Error( 'syntropic_advent_theme', ( '' === $path ? 'theme' : $path ) . ': ' . $message, array( 'path' => $path ) );
	}

	// ── contrast ────────────────────────────────────────────────────────────────

	private static function rgb( $color ) {
		return array( hexdec( substr( $color, 1, 2 ) ), hexdec( substr( $color, 3, 2 ) ), hexdec( substr( $color, 5, 2 ) ) );
	}

	private static function hex( array $rgb ) {
		$out = '#';
		foreach ( $rgb as $channel ) {
			$out .= sprintf( '%02x', (int) min( max( round( $channel ), 0 ), 255 ) );
		}
		return $out;
	}

	public static function luminance( $color ) {
		$channels = array_map(
			static function ( $c ) {
				$s = $c / 255;
				return $s <= 0.04045 ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
			},
			self::rgb( $color )
		);
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	public static function contrast( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/** `$color`, or its nearest shade towards black or white that reaches `$minimum`. */
	public static function readable( $color, $background, $minimum ) {
		if ( self::contrast( $color, $background ) >= $minimum ) {
			return $color;
		}
		$targets = array( array( 0, 0, 0 ), array( 255, 255, 255 ) );
		usort(
			$targets,
			static function ( $a, $b ) use ( $background ) {
				return self::contrast( self::hex( $b ), $background ) <=> self::contrast( self::hex( $a ), $background );
			}
		);
		list( $r, $g, $b ) = self::rgb( $color );
		for ( $step = 1; $step <= 20; $step++ ) {
			$t = $step / 20;
			foreach ( $targets as $target ) {
				$mixed = self::hex( array( $r + ( $target[0] - $r ) * $t, $g + ( $target[1] - $g ) * $t, $b + ( $target[2] - $b ) * $t ) );
				if ( self::contrast( $mixed, $background ) >= $minimum ) {
					return $mixed;
				}
			}
		}
		return self::hex( $targets[0] );
	}

	private static function fix_contrast( array &$theme ) {
		$pairs = self::CONTRAST;
		if ( 'outline' === $theme['windows']['style'] ) {
			$pairs = array_merge(
				array_values(
					array_filter(
						$pairs,
						static function ( $pair ) {
							return 'colors.windowText' !== $pair[0];
						}
					)
				),
				self::OUTLINE_CONTRAST
			);
		}
		$fixed = array();
		// A color corrected for one background may fall short of another: again until none moves.
		for ( $round = 0; $round < 4; $round++ ) {
			$moved = false;
			foreach ( $pairs as $pair ) {
				list( $fg_group, $fg_key ) = explode( '.', $pair[0] );
				list( $bg_group, $bg_key ) = explode( '.', $pair[1] );
				$current                   = $theme[ $fg_group ][ $fg_key ];
				$better                    = self::readable( $current, $theme[ $bg_group ][ $bg_key ], $pair[2] );
				if ( $better !== $current ) {
					$theme[ $fg_group ][ $fg_key ] = $better;
					$moved                         = true;
					if ( ! in_array( $pair[0], $fixed, true ) ) {
						$fixed[] = $pair[0];
					}
				}
			}
			if ( ! $moved ) {
				break;
			}
		}
		return $fixed;
	}

	// ── skins ───────────────────────────────────────────────────────────────────

	/** @return array<string, array{name: string, theme: array}> */
	public static function skins() {
		$skin = static function ( $name, array $colors, $font, array $lights, array $snow, $baubles, $stars, array $windows, array $button ) {
			return array(
				'name'        => $name,
				'colors'      => $colors,
				'font'        => $font,
				'decorations' => array(
					'lights'  => $lights,
					'snow'    => $snow,
					'baubles' => $baubles,
					'stars'   => $stars,
				),
				'windows'     => $windows,
				'texts'       => array(
					'title' => __( 'Advent calendar', 'spinacz-advent-calendar-daily-deals' ),
					'nudge' => __( "Today's window is waiting", 'spinacz-advent-calendar-daily-deals' ),
				),
				'button'      => array_merge(
					array(
						'label'    => __( 'Calendar', 'spinacz-advent-calendar-daily-deals' ),
						'position' => 'bottom-left',
						'badge'    => 'day',
					),
					$button
				),
			);
		};

		$skins = array(
			'classic'  => $skin(
				'Classic',
				array(
					'surface'    => '#fffaf0',
					'text'       => '#2b1d14',
					'muted'      => '#6b5a4b',
					'accent'     => '#a3161a',
					'accentText' => '#ffffff',
					'gold'       => '#c9a24a',
					'window'     => '#ffffff',
					'windowText' => '#2b1d14',
					'today'      => '#a3161a',
					'todayText'  => '#ffffff',
				),
				'serif',
				array(
					'enabled'   => true,
					'colors'    => array( '#ff3b30', '#ffcc00', '#34c759', '#0a84ff', '#ff9f0a' ),
					'size'      => 'medium',
					'animation' => 'twinkle',
				),
				array(
					'enabled' => false,
					'amount'  => 20,
					'color'   => '#ffffff',
				),
				true,
				false,
				array(
					'shape'         => 'rounded',
					'style'         => 'ribbon',
					'openAnimation' => 'doors',
				),
				array(
					'icon'       => 'gift',
					'size'       => 64,
					'shape'      => 'pill',
					'animation'  => 'glow',
					'background' => '#a3161a',
					'foreground' => '#ffffff',
				)
			),
			'winter'   => $skin(
				'Winter',
				array(
					'surface'    => '#f2f7fb',
					'text'       => '#13293d',
					'muted'      => '#4a6075',
					'accent'     => '#1f5f99',
					'accentText' => '#ffffff',
					'gold'       => '#8fbbe0',
					'window'     => '#ffffff',
					'windowText' => '#13293d',
					'today'      => '#1f5f99',
					'todayText'  => '#ffffff',
				),
				'system',
				array(
					'enabled'   => true,
					'colors'    => array( '#7cc4ff', '#ffffff', '#b8e1ff' ),
					'size'      => 'small',
					'animation' => 'chase',
				),
				array(
					'enabled' => true,
					'amount'  => 40,
					'color'   => '#8fbbe0',
				),
				false,
				true,
				array(
					'shape'         => 'rounded',
					'style'         => 'solid',
					'openAnimation' => 'flip',
				),
				array(
					'icon'       => 'star',
					'size'       => 64,
					'shape'      => 'pill',
					'animation'  => 'bounce',
					'background' => '#1f5f99',
					'foreground' => '#ffffff',
				)
			),
			'elegant'  => $skin(
				'Elegant',
				array(
					'surface'    => '#ffffff',
					'text'       => '#111111',
					'muted'      => '#5c5c5c',
					'accent'     => '#111111',
					'accentText' => '#ffffff',
					'gold'       => '#b08d57',
					'window'     => '#faf8f5',
					'windowText' => '#111111',
					'today'      => '#111111',
					'todayText'  => '#ffffff',
				),
				'elegant',
				array(
					'enabled'   => false,
					'colors'    => array( '#f5d48a' ),
					'size'      => 'small',
					'animation' => 'steady',
				),
				array(
					'enabled' => false,
					'amount'  => 15,
					'color'   => '#d9d9d9',
				),
				false,
				true,
				array(
					'shape'         => 'square',
					'style'         => 'outline',
					'openAnimation' => 'fade',
				),
				array(
					'icon'       => 'calendar',
					'size'       => 56,
					'shape'      => 'pill',
					'animation'  => 'glow',
					'background' => '#111111',
					'foreground' => '#ffffff',
				)
			),
			'colorful' => $skin(
				'Colorful',
				array(
					'surface'    => '#fff8e7',
					'text'       => '#2d2a4a',
					'muted'      => '#5e5a7d',
					'accent'     => '#c2185b',
					'accentText' => '#ffffff',
					'gold'       => '#ffb703',
					'window'     => '#ffffff',
					'windowText' => '#2d2a4a',
					'today'      => '#6c3fd1',
					'todayText'  => '#ffffff',
				),
				'playful',
				array(
					'enabled'   => true,
					'colors'    => array( '#ff595e', '#ffca3a', '#8ac926', '#1982c4', '#6a4c93', '#ff924c' ),
					'size'      => 'large',
					'animation' => 'chase',
				),
				array(
					'enabled' => true,
					'amount'  => 25,
					'color'   => '#8ecae6',
				),
				true,
				true,
				array(
					'shape'         => 'circle',
					'style'         => 'solid',
					'openAnimation' => 'doors',
				),
				array(
					'icon'       => 'tree',
					'size'       => 72,
					'shape'      => 'pill',
					'animation'  => 'wiggle',
					'background' => '#c2185b',
					'foreground' => '#ffffff',
				)
			),
		);

		$names = array(
			'classic'  => __( 'Classic', 'spinacz-advent-calendar-daily-deals' ),
			'winter'   => __( 'Winter', 'spinacz-advent-calendar-daily-deals' ),
			'elegant'  => __( 'Elegant', 'spinacz-advent-calendar-daily-deals' ),
			'colorful' => __( 'Colorful', 'spinacz-advent-calendar-daily-deals' ),
		);
		$out   = array();
		foreach ( $skins as $id => $theme ) {
			// In the schema's field order, as every saved and validated theme is.
			$valid      = self::validate( $theme );
			$out[ $id ] = array(
				'name'  => $names[ $id ],
				'theme' => is_wp_error( $valid ) ? $theme : $valid[0],
			);
		}
		return $out;
	}
}
