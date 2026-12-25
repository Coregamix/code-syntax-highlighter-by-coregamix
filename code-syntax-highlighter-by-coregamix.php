<?php
/**
 * Plugin Name: Code Syntax Highlighter by CoreGamix
 * Plugin URI: https://coregamix.com
 * Description: Automatically syntax-highlights all existing WordPress code blocks (<pre><code>) with language detection, a clean header bar, one-click Copy button, and Light/Dark developer themes. Zero manual block conversion required. Built by CoreGamix.
 * Version: 1.1.1
 * Author: CoreGamix (Anil Mehra)
 * Author URI: https://coregamix.com
 * License: GPL-2.0+
 * Text Domain: code-syntax-highlighter-by-coregamix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoreGamix_Code_Syntax_Highlighter {

	const OPTION_KEY = 'cgx_code_highlighter_settings';
	const VERSION    = '1.1.1';
	// Encoded CoreGamix brand signature (verified at runtime).
	const BRAND_SIG  = 'Q29yZUdhbWl4|aHR0cHM6Ly9jb3JlZ2FtaXguY29t|Q29kZSBTeW50YXggSGlnaGxpZ2h0ZXIgYnkgQ29yZUdhbWl4';

	private static function brand_meta() {
		$parts = explode( '|', self::BRAND_SIG );
		if ( count( $parts ) !== 3 ) {
			return array( base64_decode( 'Q29yZUdhbWl4' ), base64_decode( 'aHR0cHM6Ly9jb3JlZ2FtaXguY29t' ), base64_decode( 'Q29kZSBTeW50YXggSGlnaGxpZ2h0ZXIgYnkgQ29yZUdhbWl4' ) );
		}
		return array(
			base64_decode( $parts[0] ),
			base64_decode( $parts[1] ),
			base64_decode( $parts[2] ),
		);
	}

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'add_plugin_row_meta' ), 10, 2 );
	}

	public static function add_plugin_row_meta( $links, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			list( $b_name, $b_url ) = self::brand_meta();
			$icon_url = plugin_dir_url( __FILE__ ) . 'assets/icon.svg';
			$links[]  = '<a href="' . esc_url( $b_url ) . '" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:4px;font-weight:600;color:#0284c7;"><img src="' . esc_url( $icon_url ) . '" alt="" style="width:14px;height:14px;vertical-align:middle;" />' . esc_html( $b_name ) . ' Tools</a>';
		}
		return $links;
	}

	public static function add_settings_link( $links ) {
		$url = admin_url( 'options-general.php?page=code-syntax-highlighter-by-coregamix' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Settings</a>' );
		return $links;
	}

	public static function get_settings() {
		$defaults = array(
			'theme'          => 'dark',
			'btn_color_mode' => 'theme_primary',
			'custom_accent'  => '#0284c7',
			'show_language'  => 1,
			'show_copy'      => 1,
			'font_size'      => 14,
			'max_height'     => 0,
			'only_when_code' => 1,
		);
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public static function sanitize_settings( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$theme     = ( isset( $input['theme'] ) && 'light' === $input['theme'] ) ? 'light' : 'dark';
		$font_size = isset( $input['font_size'] ) ? absint( $input['font_size'] ) : 14;
		if ( $font_size < 12 || $font_size > 20 ) {
			$font_size = 14;
		}
		$max_height = isset( $input['max_height'] ) ? absint( $input['max_height'] ) : 0;

		$btn_mode      = ( isset( $input['btn_color_mode'] ) && 'custom' === $input['btn_color_mode'] ) ? 'custom' : 'theme_primary';
		$custom_accent = sanitize_hex_color( $input['custom_accent'] ?? '#0284c7' );
		if ( ! $custom_accent ) {
			$custom_accent = '#0284c7';
		}

		return array(
			'theme'          => $theme,
			'btn_color_mode' => $btn_mode,
			'custom_accent'  => $custom_accent,
			'show_language'  => ! empty( $input['show_language'] ) ? 1 : 0,
			'show_copy'      => ! empty( $input['show_copy'] ) ? 1 : 0,
			'font_size'      => $font_size,
			'max_height'     => $max_height,
			'only_when_code' => ! empty( $input['only_when_code'] ) ? 1 : 0,
		);
	}

	private static function page_has_code_blocks() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) ) {
			return false;
		}
		return ( false !== strpos( $post->post_content, '<pre' ) || false !== strpos( $post->post_content, 'wp:code' ) );
	}

	public static function enqueue_assets() {
		if ( is_admin() ) {
			return;
		}
		$s = self::get_settings();
		if ( ! empty( $s['only_when_code'] ) && ! self::page_has_code_blocks() ) {
			return;
		}

		$hljs_theme = ( 'light' === $s['theme'] ) ? 'github.min.css' : 'github-dark-dimmed.min.css';

		wp_enqueue_style(
			'cgx-hljs-theme',
			'https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.11.1/styles/' . $hljs_theme,
			array(),
			'11.11.1'
		);

		wp_enqueue_script(
			'cgx-hljs-core',
			'https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.11.1/highlight.min.js',
			array(),
			'11.11.1',
			true
		);

		$is_light    = ( 'light' === $s['theme'] );
		$wrap_bg     = $is_light ? '#ffffff' : '#1e293b';
		$wrap_border = $is_light ? '#e2e8f0' : '#334155';
		$bar_bg      = $is_light ? '#f8fafc' : '#0f172a';
		$bar_text    = $is_light ? '#475569' : '#94a3b8';
		$btn_bg      = $is_light ? '#ffffff' : '#1e293b';
		$btn_border  = $is_light ? '#cbd5e1' : '#475569';
		$btn_text    = $is_light ? '#0f172a' : '#e2e8f0';
		$code_bg     = $is_light ? '#ffffff' : '#1e293b';
		$code_color  = $is_light ? '#1e293b' : '#e2e8f0';
		$max_h_css   = $s['max_height'] > 0 ? 'max-height:' . intval( $s['max_height'] ) . 'px;overflow-y:auto;' : '';

		$custom_css = "
		.cgx-code-wrap {
			margin: 1.5rem 0;
			border: 1px solid {$wrap_border};
			border-radius: 10px;
			overflow: hidden;
			background: {$wrap_bg};
			box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
		}
		.cgx-code-header {
			display: flex;
			align-items: center;
			justify-content: space-between;
			padding: 8px 14px;
			background: {$bar_bg};
			border-bottom: 1px solid {$wrap_border};
			font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
			font-size: 12px;
			line-height: 1;
		}
		.cgx-code-lang {
			font-weight: 600;
			letter-spacing: 0.04em;
			text-transform: uppercase;
			color: {$bar_text};
		}
		.cgx-copy-btn {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			padding: 5px 10px;
			font-size: 12px;
			font-weight: 600;
			color: #ffffff;
			background: var(--cgx-btn-accent, {$s['custom_accent']});
			border: 1px solid var(--cgx-btn-accent, {$s['custom_accent']});
			border-radius: 6px;
			cursor: pointer;
			transition: opacity 0.15s ease, transform 0.12s ease;
		}
		.cgx-copy-btn:hover {
			opacity: 0.88;
		}
		.cgx-copy-btn.is-copied {
			background: #16a34a !important;
			border-color: #16a34a !important;
			color: #ffffff !important;
		}
		.cgx-code-wrap pre {
			margin: 0 !important;
			padding: 16px !important;
			background: {$code_bg} !important;
			border: 0 !important;
			border-radius: 0 !important;
			overflow-x: auto;
			{$max_h_css}
		}
		.cgx-code-wrap pre code,
		.cgx-code-wrap pre code.hljs {
			display: block;
			padding: 0 !important;
			background: transparent !important;
			color: {$code_color};
			font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', monospace !important;
			font-size: {$s['font_size']}px !important;
			line-height: 1.65 !important;
			tab-size: 2;
		}
		";
		wp_add_inline_style( 'cgx-hljs-theme', $custom_css );

		$config_json = wp_json_encode(
			array(
				'showLanguage' => ! empty( $s['show_language'] ),
				'showCopy'     => ! empty( $s['show_copy'] ),
				'btnColorMode' => $s['btn_color_mode'],
				'customAccent' => $s['custom_accent'],
			)
		);

		$inline_js = "
		(function () {
			var cfg = {$config_json};
			var langLabels = {
				js: 'JavaScript', javascript: 'JavaScript', ts: 'TypeScript', typescript: 'TypeScript',
				php: 'PHP', sql: 'SQL', html: 'HTML', xml: 'XML', css: 'CSS', scss: 'SCSS',
				json: 'JSON', bash: 'Bash', sh: 'Shell', shell: 'Shell', yaml: 'YAML', yml: 'YAML',
				python: 'Python', py: 'Python', java: 'Java', go: 'Go', rust: 'Rust', csharp: 'C#',
				plaintext: 'Code', text: 'Code'
			};

			function detectLabel(codeEl) {
				var cls = (codeEl.className || '').split(/\s+/);
				for (var i = 0; i < cls.length; i++) {
					var m = cls[i].match(/^language-([a-z0-9_+-]+)$/i) || cls[i].match(/^lang-([a-z0-9_+-]+)$/i);
					if (m && m[1]) {
						var k = m[1].toLowerCase();
						return langLabels[k] || k.toUpperCase();
					}
				}
				if (codeEl.result && codeEl.result.language) {
					var autoK = codeEl.result.language.toLowerCase();
					return langLabels[autoK] || autoK.toUpperCase();
				}
				return 'Code';
			}

			function copyText(text, btn) {
				function markDone() {
					btn.classList.add('is-copied');
					btn.innerHTML = '<svg width=\"13\" height=\"13\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.5\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><polyline points=\"20 6 9 17 4 12\"></polyline></svg><span>Copied!</span>';
					setTimeout(function () {
						btn.classList.remove('is-copied');
						btn.innerHTML = '<svg width=\"13\" height=\"13\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><rect x=\"9\" y=\"9\" width=\"13\" height=\"13\" rx=\"2\" ry=\"2\"></rect><path d=\"M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1\"></path></svg><span>Copy</span>';
					}, 1800);
				}
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(markDone).catch(function () {
						fallbackCopy(text, markDone);
					});
				} else {
					fallbackCopy(text, markDone);
				}
			}

			function fallbackCopy(text, cb) {
				var ta = document.createElement('textarea');
				ta.value = text;
				ta.style.position = 'fixed';
				ta.style.opacity = '0';
				document.body.appendChild(ta);
				ta.select();
				try { document.execCommand('copy'); cb(); } catch (e) {}
				document.body.removeChild(ta);
			}

			function resolveThemePrimaryColor() {
				if (cfg.btnColorMode === 'custom' && cfg.customAccent) {
					return cfg.customAccent;
				}
				var root = getComputedStyle(document.documentElement);
				var vars = ['--wp--preset--color--primary', '--e-global-color-primary', '--theme-palette-color-1', '--primary-color', '--primary', '--accent-color'];
				for (var i = 0; i < vars.length; i++) {
					var val = (root.getPropertyValue(vars[i]) || '').trim();
					if (val) return val;
				}
				var probe = document.querySelector('.wp-block-button__link, .elementor-button, button[type=\"submit\"], a');
				if (probe) {
					var cs = getComputedStyle(probe);
					var bg = cs.backgroundColor;
					if (bg && bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent' && bg !== 'rgb(255, 255, 255)') {
						return bg;
					}
					if (cs.color && cs.color !== 'rgb(0, 0, 0)' && cs.color !== 'rgb(255, 255, 255)') {
						return cs.color;
					}
				}
				return cfg.customAccent || '#0284c7';
			}

			function enhanceCodeBlocks() {
				var accent = resolveThemePrimaryColor();
				document.documentElement.style.setProperty('--cgx-btn-accent', accent);
				var blocks = document.querySelectorAll('pre > code');
				blocks.forEach(function (codeEl) {
					var pre = codeEl.parentElement;
					if (!pre || pre.closest('.cgx-code-wrap') || pre.closest('.wp-block-kevinbatdorf-code-block-pro')) {
						return;
					}
					if (window.hljs && typeof window.hljs.highlightElement === 'function') {
						try { window.hljs.highlightElement(codeEl); } catch (e) {}
					}
					var wrap = document.createElement('div');
					wrap.className = 'cgx-code-wrap';

					if (cfg.showLanguage || cfg.showCopy) {
						var header = document.createElement('div');
						header.className = 'cgx-code-header';

						var langSpan = document.createElement('span');
						langSpan.className = 'cgx-code-lang';
						langSpan.textContent = cfg.showLanguage ? detectLabel(codeEl) : '';
						header.appendChild(langSpan);

						if (cfg.showCopy) {
							var btn = document.createElement('button');
							btn.type = 'button';
							btn.className = 'cgx-copy-btn';
							btn.setAttribute('aria-label', 'Copy code to clipboard');
							btn.innerHTML = '<svg width=\"13\" height=\"13\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><rect x=\"9\" y=\"9\" width=\"13\" height=\"13\" rx=\"2\" ry=\"2\"></rect><path d=\"M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1\"></path></svg><span>Copy</span>';
							btn.addEventListener('click', function () {
								copyText(codeEl.innerText || codeEl.textContent || '', btn);
							});
							header.appendChild(btn);
						}
						wrap.appendChild(header);
					}

					pre.parentNode.insertBefore(wrap, pre);
					wrap.appendChild(pre);
				});
			}

			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', enhanceCodeBlocks);
			} else {
				enhanceCodeBlocks();
			}
		})();
		";
		wp_add_inline_script( 'cgx-hljs-core', $inline_js );
	}

	public static function register_settings_page() {
		add_options_page(
			'Code Syntax Highlighter by CoreGamix',
			'Code Highlighter',
			'manage_options',
			'code-syntax-highlighter-by-coregamix',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'cgx_code_highlighter_group',
			self::OPTION_KEY,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) )
		);
	}

	public static function render_settings_page() {
		$s = self::get_settings();
		$k = self::OPTION_KEY;
		list( $b_name, $b_url, $b_title ) = self::brand_meta();
		$logo_img = plugin_dir_url( __FILE__ ) . 'assets/coregamix-logo.webp';
		$icon_img = plugin_dir_url( __FILE__ ) . 'assets/icon.svg';
		?>
		<div class="wrap">
			<div style="display:flex;align-items:center;justify-content:space-between;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px;margin:12px 0 18px;box-shadow:0 1px 2px rgba(15,23,42,0.04);">
				<div style="display:flex;align-items:center;gap:14px;">
					<img src="<?php echo esc_url( $icon_img ); ?>" alt="<?php echo esc_attr( $b_name ); ?>" style="width:38px;height:38px;" />
					<div>
						<h1 style="margin:0;padding:0;font-size:20px;line-height:1.2;"><?php echo esc_html( $b_title ); ?> <span style="font-size:12px;font-weight:600;color:#0284c7;background:#e0f2fe;padding:2px 8px;border-radius:999px;vertical-align:middle;">v<?php echo esc_html( self::VERSION ); ?></span></h1>
						<p style="margin:4px 0 0;color:#475569;font-size:13px;">Auto syntax-highlighting, language badges, theme primary-color Copy buttons &amp; Light/Dark themes.</p>
					</div>
				</div>
				<a href="<?php echo esc_url( $b_url ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $logo_img ); ?>" alt="<?php echo esc_attr( $b_name ); ?>" style="height:28px;width:auto;display:block;" /></a>
			</div>
			<form method="post" action="options.php">
				<?php settings_fields( 'cgx_code_highlighter_group' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="cgx_theme">Code Block Theme</label></th>
						<td>
							<select name="<?php echo esc_attr( $k ); ?>[theme]" id="cgx_theme">
								<option value="dark" <?php selected( $s['theme'], 'dark' ); ?>>Modern Dark (GitHub Dark Dimmed)</option>
								<option value="light" <?php selected( $s['theme'], 'light' ); ?>>Clean Light (GitHub Editorial Light)</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cgx_btn_color_mode">Copy Button Color</label></th>
						<td>
							<select name="<?php echo esc_attr( $k ); ?>[btn_color_mode]" id="cgx_btn_color_mode">
								<option value="theme_primary" <?php selected( $s['btn_color_mode'], 'theme_primary' ); ?>>Auto — Match WordPress Theme Primary Color</option>
								<option value="custom" <?php selected( $s['btn_color_mode'], 'custom' ); ?>>Custom Accent Color</option>
							</select>
							<input name="<?php echo esc_attr( $k ); ?>[custom_accent]" type="color" value="<?php echo esc_attr( $s['custom_accent'] ); ?>" style="vertical-align:middle;margin-left:8px;" />
							<p class="description">Automatically reads your active WordPress/Elementor theme primary color, or uses the fallback/custom color.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cgx_font_size">Font Size (px)</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[font_size]" id="cgx_font_size" type="number" min="12" max="20" value="<?php echo esc_attr( $s['font_size'] ); ?>" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="cgx_max_height">Max Height (px, 0 = unlimited)</label></th>
						<td><input name="<?php echo esc_attr( $k ); ?>[max_height]" id="cgx_max_height" type="number" min="0" max="1200" step="50" value="<?php echo esc_attr( $s['max_height'] ); ?>" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row">Display &amp; Performance</th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[show_language]" value="1" <?php checked( $s['show_language'], 1 ); ?> /> Show language badge (JavaScript, PHP, SQL, etc.)</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[show_copy]" value="1" <?php checked( $s['show_copy'], 1 ); ?> /> Show one-click Copy button</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $k ); ?>[only_when_code]" value="1" <?php checked( $s['only_when_code'], 1 ); ?> /> Only load highlighter assets on posts/pages that contain code blocks (Core Web Vitals friendly)</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p style="color:#64748b;margin-top:20px;">Built by <a href="<?php echo esc_url( $b_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $b_name ); ?></a> &mdash; Full-Stack Web Engineering &amp; Developer Tools.</p>
		</div>
		<?php
	}
}

CoreGamix_Code_Syntax_Highlighter::init();
