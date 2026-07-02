=== Weather Widget ===

Tags: weather, shortcode, OpenWeather, API
Requires at least: 5.0
Tested up to: 6.5
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

== Description ==

Weather Widget is a simple WordPress plugin that displays the current weather for a selected city using the OpenWeather API.

The plugin registers the [weather_widget] shortcode, fetches real-time weather information using the WordPress HTTP API (wp_remote_get), and displays the city name, current temperature, and weather description.

To improve performance and reduce unnecessary API requests, weather data is cached for one hour using the WordPress Transients API.

== Features ==

* Register a weather shortcode.
* Fetch real-time weather using the OpenWeather API.
* Display city name, temperature, and weather description.
* Support Celsius and Fahrenheit units.
* Cache weather data for one hour using WordPress Transients.
* Uses the WordPress HTTP API (`wp_remote_get`).
* Sanitizes user input and escapes output.
* Handles API and network errors gracefully.

== Installation ==

1. Download or clone this repository.
2. Copy the `weather-widget` folder to the `wp-content/plugins/` directory.
3. Add your OpenWeather API key in `wp-config.php`:

   define( 'OPENWEATHER_API_KEY', 'YOUR_API_KEY' );

4. Activate the plugin from the WordPress Admin dashboard.

== Usage ==

Default city (London):

    [weather_widget]

Display weather for a specific city:

    [weather_widget city="Mumbai"]

Display weather in Fahrenheit:

    [weather_widget city="New York" unit="fahrenheit"]

== Notes ==

* An OpenWeather API key is required.
* Weather data is cached for one hour to improve performance.
* Invalid cities or API errors are displayed with a user-friendly message.

== Changelog ==

= 1.0.0 =
* Initial release.