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

// Appended inside every link that opens a new tab, so screen readers say so.
$c4p_new_tab = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'custom-404-pro' ) . '</span>';
?>


<div class="wrap">
	<h1><?php esc_html_e( 'Custom 404 Pro Info', 'custom-404-pro' ); ?></h1>
	<div id="poststuff">
		<div id="post-body" class="metabox-holder columns-2">
			<div id="post-body-content">
				<div class="postbox">
					<h2 class="hndle"><span><?php esc_html_e( 'About the Author', 'custom-404-pro' ); ?></span></h2>
					<div class="inside">
						<div class="c4p-clearfix">
							<div class="c4p-left">
								<?php // Decorative: the text beside it names the author. ?>
								<img src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'me.jpg' ); ?>" class="c4p-author-image" alt="" width="392" height="392" />
							</div>
							<div class="c4p-left" style="width: 70%">
								<p><?php esc_html_e( 'Hi.', 'custom-404-pro' ); ?></p>
								<p>
									<?php
									/* translators: %s: the author's name, in bold */
									echo wp_kses_post( sprintf( __( 'My name is %s and I\'m a Front-End Web Developer.', 'custom-404-pro' ), '<b>Kunal Nagar</b>' ) );
									?>
								</p>
								<p>
									<?php
									echo wp_kses_post(
										sprintf(
											/* translators: 1: opening link tag, 2: closing link tag */
											__( 'For more info and résumé, you can visit my %1$swebsite%2$s.', 'custom-404-pro' ),
											'<a href="https://www.kunalnagar.in" target="_blank" rel="noopener noreferrer">',
											$c4p_new_tab . '</a>'
										)
									);
									?>
								</p>
							</div>
						</div>
					</div>
				</div>
			</div>
			<div id="postbox-container-1" class="postbox-container">
				<div class="postbox">
					<h2 class="hndle"><?php esc_html_e( 'Like the plugin?', 'custom-404-pro' ); ?></h2>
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
					<h2 class="hndle"><?php esc_html_e( 'Plugin Info', 'custom-404-pro' ); ?></h2>
					<div class="inside">
						<div class="misc-pub-section">
							<span class="c4p-info-label"><?php esc_html_e( 'Name:', 'custom-404-pro' ); ?></span>
							<span>
							<b><?php echo esc_html( $c4p_plugin_data['Name'] ); ?></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<span class="c4p-info-label"><?php esc_html_e( 'Version:', 'custom-404-pro' ); ?></span>
							<span>
							<b><?php echo esc_html( $c4p_plugin_data['Version'] ); ?></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<span class="c4p-info-label"><?php esc_html_e( 'Author:', 'custom-404-pro' ); ?></span>
							<span>
							<b><a href="<?php echo esc_url( $c4p_plugin_data['AuthorURI'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $c4p_plugin_data['Author'] ) . wp_kses_post( $c4p_new_tab ); ?></a></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<span class="c4p-info-label"><?php esc_html_e( 'Email:', 'custom-404-pro' ); ?></span>
							<span>
							<b><a href="mailto:hireme@kunalnagar.in">hireme@kunalnagar.in</a></b>
							</span>
						</div>
						<div class="misc-pub-section">
							<span class="c4p-info-label"><?php esc_html_e( 'Need help?', 'custom-404-pro' ); ?></span>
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
