<?php
/**
 * Plugin Name: Weather Widget
 * Description: Registers a [weather_widget city="London"] shortcode that fetches
 *              real-time weather data from OpenWeatherMap and displays it on the frontend.
 * Version:     1.0.0
 * Author:      WP Developer
 * License:     GPL2
 */

// Block direct file access — standard WordPress security practice.
defined( 'ABSPATH' ) || exit;

/**
 * -------------------------------------------------------------------
 * API KEY CONFIGURATION
 * -------------------------------------------------------------------
 * Get your free API key at https://openweathermap.org/ (Free: 60 calls/min).
 *
 * Option 2: Define inyour wp-config.php — preferred for security:
 *   define( 'OPENWEATHER_API_KEY', 'your_key_here' );
 * -------------------------------------------------------------------
 */
if ( ! defined( 'OPENWEATHER_API_KEY' ) ) {
	define( 'OPENWEATHER_API_KEY', 'API_KEY' );
}

/**
 * Class Weather_Widget
 *
 * Encapsulates all plugin logic:
 *  - Shortcode registration
 *  - Attribute parsing and sanitization
 *  - API requests via wp_remote_get()
 *  - Response caching via WordPress Transients
 *  - Escaped HTML output
 */
class Weather_Widget {

	/** OpenWeatherMap current weather endpoint. */
	const API_URL = 'https://api.openweathermap.org/data/2.5/weather';

	/** How long to cache a successful response (seconds). */
	const CACHE_SUCCESS = HOUR_IN_SECONDS; // 3600 seconds

	/** How long to cache an error so we don't spam the API (seconds). */
	const CACHE_ERROR = 5 * MINUTE_IN_SECONDS; // 300 seconds

	/**
	 * Hook the shortcode into WordPress.
	 * Called on 'plugins_loaded' so all WP APIs are ready.
	 */
	public static function register() {
		add_shortcode( 'weather_widget', [ __CLASS__, 'render' ] );
	}

	/**
	 * Shortcode callback: [weather_widget city="London" unit="celsius"]
	 *
	 * Parses attributes, validates them, fetches data, and returns
	 * the escaped HTML string that WordPress injects into the page.
	 *
	 * @param array $atts Shortcode attributes from the editor.
	 * @return string     Safe HTML output.
	 */
	public static function render( $atts ) {

		// Merge provided attributes with defaults.
		$atts = shortcode_atts(
			[
				'city' => 'London',
				'unit' => 'celsius',   // 'celsius' or 'fahrenheit'
			],
			$atts,
			'weather_widget'
		);

		// Sanitize inputs — never trust user-supplied shortcode values.
		$city = sanitize_text_field( $atts['city'] );
		$unit = sanitize_key( $atts['unit'] );

		// Whitelist the unit value to prevent unexpected strings reaching the API.
		if ( ! in_array( $unit, [ 'celsius', 'fahrenheit' ], true ) ) {
			$unit = 'celsius';
		}

		// Guard: city must not be empty.
		if ( '' === $city ) {
			return '<p class="weather-widget-error">'
				. esc_html__( 'Please provide a city name, e.g. [weather_widget city="London"].', 'weather-widget' )
				. '</p>';
		}

		// Guard: plugin won't work without an API key.
		if ( '' === OPENWEATHER_API_KEY ) {
			return '<p class="weather-widget-error">'
				. wp_kses(
					/* translators: %s: link to openweathermap.org */
					sprintf(
						__( 'OpenWeather API key is missing. Define <code>OPENWEATHER_API_KEY</code> in wp-config.php or the plugin file. Get a free key at %s.', 'weather-widget' ),
						'<a href="https://openweathermap.org/" target="_blank" rel="noopener noreferrer">openweathermap.org</a>'
					),
					[
						'a'    => [ 'href' => [], 'target' => [], 'rel' => [] ],
						'code' => [],
					]
				)
				. '</p>';
		}

		// Fetch weather — returns an array on success, WP_Error on failure.
		$data = self::get_weather( $city, $unit );

		if ( is_wp_error( $data ) ) {
			// Display the error message, safely escaped.
			return '<p class="weather-widget-error">' . esc_html( $data->get_error_message() ) . '</p>';
		}

		// Build the degree symbol for display.
		$symbol = ( 'fahrenheit' === $unit ) ? '°F' : '°C';

		/*
		 * Output the result.
		 * Every dynamic value is run through esc_html() before being
		 * printed — this prevents XSS regardless of what the API returns.
		 */
		ob_start();
		?>
		<span class="weather-widget">
			<strong class="weather-widget__city"><?php echo esc_html( $data['city'] ); ?></strong>:
			<span class="weather-widget__temp"><?php echo esc_html( $data['temp'] . $symbol ); ?></span>,
			<span class="weather-widget__desc"><?php echo esc_html( $data['desc'] ); ?></span>
		</span>
		<?php
		return ob_get_clean();
	}

	/**
	 * Fetch current weather for a city from OpenWeatherMap.
	 *
	 * Uses WordPress Transients as a cache layer:
	 *  - Successful responses are stored for 1 hour.
	 *  - Failed responses are stored for 5 minutes to prevent hammering
	 *    the API during network issues or API outages.
	 *
	 * @param string $city City name (sanitized).
	 * @param string $unit 'celsius' or 'fahrenheit'.
	 * @return array|WP_Error  Associative array with city/temp/desc on success.
	 */
	private static function get_weather( $city, $unit ) {

		// Build a unique cache key from the city + unit combination.
		$cache_key = 'ww_' . md5( strtolower( $city ) . '_' . $unit );

		$cached = get_transient( $cache_key );

		// Cache hit — return early without an API call.
		if ( false !== $cached ) {
			if ( isset( $cached['is_error'] ) ) {
				return new WP_Error( 'weather_cached_error', $cached['message'] );
			}
			return $cached;
		}

		// Map our unit value to OpenWeather's expected parameter.
		// 'metric' returns °C, 'imperial' returns °F.
		$api_units = ( 'fahrenheit' === $unit ) ? 'imperial' : 'metric';

		// Build the request URL using add_query_arg() — handles encoding automatically.
		$url = add_query_arg(
			[
				'q'     => rawurlencode( $city ),
				'appid' => OPENWEATHER_API_KEY,
				'units' => $api_units,
			],
			self::API_URL
		);

		/*
		 * Make the HTTP request using the WordPress HTTP API.
		 * wp_remote_get() abstracts cURL/streams and handles SSL, redirects, etc.
		 */
		$response = wp_remote_get( $url, [ 'timeout' => 10 ] );

		// wp_remote_get() itself can return a WP_Error on transport failure.
		if ( is_wp_error( $response ) ) {
			$err = __( 'Could not connect to OpenWeatherMap. Please try again later.', 'weather-widget' );
			set_transient( $cache_key, [ 'is_error' => true, 'message' => $err ], self::CACHE_ERROR );
			return new WP_Error( 'weather_connect_error', $err );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );

		// A non-200 status means the API rejected the request (bad key, city not found, etc.).
		if ( 200 !== $status ) {
			// The API returns a human-readable 'message' field for most errors.
			$err = ! empty( $body['message'] ) ? ucwords( $body['message'] ) : sprintf(
				/* translators: %d: HTTP status code */
				__( 'OpenWeatherMap API error (HTTP %d).', 'weather-widget' ),
				$status
			);
			set_transient( $cache_key, [ 'is_error' => true, 'message' => $err ], self::CACHE_ERROR );
			return new WP_Error( 'weather_api_error', $err );
		}

		// Parse the fields we need from the response body.
		$temp = isset( $body['main']['temp'] )            ? round( $body['main']['temp'] )             : null;
		$desc = isset( $body['weather'][0]['description'] ) ? ucwords( $body['weather'][0]['description'] ) : '';
		$name = isset( $body['name'] )                    ? $body['name']                              : $city;

		if ( null === $temp ) {
			$err = __( 'Weather response was missing temperature data.', 'weather-widget' );
			set_transient( $cache_key, [ 'is_error' => true, 'message' => $err ], self::CACHE_ERROR );
			return new WP_Error( 'weather_parse_error', $err );
		}

		$result = [
			'city' => $name,
			'temp' => $temp,
			'desc' => $desc,
		];

		// Cache the successful result for 1 hour.
		set_transient( $cache_key, $result, self::CACHE_SUCCESS );

		return $result;
	}
}

// Initialise the plugin after WordPress has fully loaded.
add_action( 'plugins_loaded', [ 'Weather_Widget', 'register' ] );
