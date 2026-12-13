<?php
/**
 * About page view.
 *
 * @package Custom_404_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Relative to this file, so it works whatever the plugin's folder is called
// (a GitHub download unpacks to custom-404-pro-master, for example).
// Without markup: by default Title and Author come back wrapped in links,
// and the escaped Title used to show the raw <a href="..."> tag as text.
$c4p_plugin_data = get_plugin_data( dirname( __DIR__, 2 ) . '/custom-404-pro.php', false );
?>


<div class="wrap">
	<h1><?php esc_html_e( 'Custom 404 Pro Info', 'custom-404-pro' ); ?></h1>
	<div id="poststuff">
		<div id="post-body" class="metabox-holder columns-2">
			<div id="post-body-content">
				<div class="postbox">
					<h3 class="hndle"><span><?php esc_html_e( 'About the Author', 'custom-404-pro' ); ?></span></h3>
					<div class="inside">
						<div class="c4p-clearfix">
							<div class="c4p-left">
								<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'me.jpg' ); ?>" class="c4p-author-image"/>
							</div>
							<div class="c4p-left" style="width: 70%">
								<p>Hi.</p>
								<p>My name is <b>Kunal Nagar</b> and I'm a Front-End Web Developer.</p>
								<p>For more info and résumé, you can visit my <a href="https://www.kunalnagar.in" target="_blank" rel="noopener noreferrer">website</a>.</p>
							</div>
						</div>
					</div>
				</div>
			</div>
			<div id="postbox-container-1" class="postbox-container">
				<div class="postbox">
					<h3 class="hndle ui-sortable-handle"><?php esc_html_e( 'Like the plugin?', 'custom-404-pro' ); ?></h3>
					<div class="inside">
						<div class="misc-pub-section">
							<?php // A plain link: nothing is loaded from PayPal until the admin chooses to go there. ?>
							<a class="button button-primary" href="https://www.paypal.com/donate/?business=YEKFFE2HSGHTJ&amp;no_recurring=0&amp;currency_code=CAD" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Donate with PayPal', 'custom-404-pro' ); ?>
								<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'custom-404-pro' ); ?></span>
							</a>
						</div>
					</div>
				</div>
				<div class="postbox">
					<h3 class="hndle ui-sortable-handle"><?php esc_html_e( 'Plugin Info', 'custom-404-pro' ); ?></h3>
					<div class="inside">
						<div class="misc-pub-section">
							<label><?php esc_html_e( 'Name:', 'custom-404-pro' ); ?></label>
							<span>
							<b><?php echo esc_html( $c4p_plugin_data['Name'] ); ?></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<label><?php esc_html_e( 'Version:', 'custom-404-pro' ); ?></label>
							<span>
							<b><?php echo esc_html( $c4p_plugin_data['Version'] ); ?></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<label><?php esc_html_e( 'Author:', 'custom-404-pro' ); ?></label>
							<span>
							<b><a href="<?php echo esc_url( $c4p_plugin_data['AuthorURI'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $c4p_plugin_data['Author'] ); ?></a></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<label><?php esc_html_e( 'Email:', 'custom-404-pro' ); ?></label>
							<span>
							<b><a href="mailto:hireme@kunalnagar.in">hireme@kunalnagar.in</a></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<label><?php esc_html_e( 'Need help?', 'custom-404-pro' ); ?></label>
							<span>
							<b><a href="https://github.com/kunalnagar/custom-404-pro/issues"><?php esc_html_e( 'Create an Issue', 'custom-404-pro' ); ?></a></b>
							</span>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
