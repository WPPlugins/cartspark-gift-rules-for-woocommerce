<?php
/**
 * Admin screen: WooCommerce → Free Gift.
 *
 * @package CartSparkGiftRules
 */

defined( 'ABSPATH' ) || exit;

class CSGIFT_Admin {

	const PAGE = 'csgift-free-gift';

	private static $instance = null;
	private $hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_csgift_save', array( $this, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CSGIFT_FILE ), array( $this, 'action_links' ) );
	}

	public function menu() {
		$this->hook = add_submenu_page(
			'woocommerce',
			__( 'Free Gift Offers', 'cartspark-gift-rules-for-woocommerce' ),
			__( 'Free Gift', 'cartspark-gift-rules-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'cartspark-gift-rules-for-woocommerce' ) . '</a>' );
		return $links;
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'csgift-admin', CSGIFT_URL . 'assets/admin.css', array(), CSGIFT_VERSION );
		wp_enqueue_script( 'csgift-admin', CSGIFT_URL . 'assets/admin.js', array( 'jquery', 'wc-enhanced-select' ), CSGIFT_VERSION, true );
	}

	/* ------------------------------------------------------------------ */
	/* Save                                                                */
	/* ------------------------------------------------------------------ */

	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cartspark-gift-rules-for-woocommerce' ) );
		}
		check_admin_referer( 'csgift_save_settings' );

		$post    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$skipped = 0;

		$settings = array(
			'enabled'        => ! empty( $post['enabled'] ) ? 'yes' : 'no',
			'mode'           => ( isset( $post['mode'] ) && 'all' === $post['mode'] ) ? 'all' : 'highest',
			'basis'          => ( isset( $post['basis'] ) && 'before_discount' === $post['basis'] ) ? 'before_discount' : 'after_discount',
			'show_progress'  => ! empty( $post['show_progress'] ) ? 'yes' : 'no',
			'progress_text'  => isset( $post['progress_text'] ) ? sanitize_text_field( $post['progress_text'] ) : '',
			'qualified_text' => isset( $post['qualified_text'] ) ? sanitize_text_field( $post['qualified_text'] ) : '',
			'rules'          => array(),
		);

		$defaults = CSGIFT_Settings::defaults();
		if ( '' === $settings['progress_text'] ) {
			$settings['progress_text'] = $defaults['progress_text'];
		}
		if ( '' === $settings['qualified_text'] ) {
			$settings['qualified_text'] = $defaults['qualified_text'];
		}

		$raw_rules = isset( $post['rules'] ) && is_array( $post['rules'] ) ? $post['rules'] : array();

		foreach ( $raw_rules as $raw ) {
			$trigger          = isset( $raw['trigger'] ) && in_array( $raw['trigger'], array( 'amount', 'product', 'items' ), true ) ? $raw['trigger'] : 'amount';
			$threshold        = isset( $raw['threshold'] ) ? (float) wc_format_decimal( $raw['threshold'] ) : 0;
			$product_id       = isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0;
			$trigger_products = isset( $raw['trigger_products'] ) ? array_values( array_filter( array_map( 'absint', (array) $raw['trigger_products'] ) ) ) : array();
			$min_qty          = max( 1, isset( $raw['min_qty'] ) ? absint( $raw['min_qty'] ) : 1 );

			$valid = (bool) $product_id;
			if ( 'amount' === $trigger && $threshold <= 0 ) {
				$valid = false;
			}
			if ( 'product' === $trigger && ! $trigger_products ) {
				$valid = false;
			}

			if ( ! $valid ) {
				$skipped++;
				continue;
			}

			$id = isset( $raw['id'] ) ? sanitize_key( $raw['id'] ) : '';
			if ( '' === $id ) {
				$id = 'r' . strtolower( wp_generate_password( 8, false, false ) );
			}

			$settings['rules'][] = array(
				'id'         => $id,
				'enabled'    => ! empty( $raw['enabled'] ) ? 'yes' : 'no',
				'label'            => isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '',
				'trigger'          => $trigger,
				'threshold'        => 'amount' === $trigger ? $threshold : 0,
				'trigger_products' => 'product' === $trigger ? $trigger_products : array(),
				'min_qty'          => $min_qty,
				'product_id'       => $product_id,
				'qty'        => max( 1, isset( $raw['qty'] ) ? absint( $raw['qty'] ) : 1 ),
				'start'      => $this->clean_date( isset( $raw['start'] ) ? $raw['start'] : '' ),
				'end'        => $this->clean_date( isset( $raw['end'] ) ? $raw['end'] : '' ),
			);
		}

		update_option( CSGIFT_Settings::OPTION, $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'updated' => 1,
					'skipped' => $skipped,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private function clean_date( $value ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) ) {
			return '';
		}
		return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ? $value : '';
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                              */
	/* ------------------------------------------------------------------ */

	public function render() {
		$s = CSGIFT_Settings::get();
		?>
		<div class="wrap csgift-wrap">
			<h1><?php esc_html_e( 'Free Gift Offers', 'cartspark-gift-rules-for-woocommerce' ); ?></h1>

			<?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Free gift settings saved.', 'cartspark-gift-rules-for-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! empty( $_GET['skipped'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-warning is-dismissible"><p>
					<?php
					/* translators: %d: number of rows */
					printf( esc_html__( '%d offer row(s) were not saved because the gift product, amount or "buy" products were missing.', 'cartspark-gift-rules-for-woocommerce' ), absint( $_GET['skipped'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="csgift_save" />
				<?php wp_nonce_field( 'csgift_save_settings' ); ?>

				<h2><?php esc_html_e( 'General', 'cartspark-gift-rules-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable free gifts', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="yes" <?php checked( $s['enabled'], 'yes' ); ?> /> <?php esc_html_e( 'Turn the free gift feature on', 'cartspark-gift-rules-for-woocommerce' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'When several offers are reached', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
						<td>
							<select name="mode">
								<option value="highest" <?php selected( $s['mode'], 'highest' ); ?>><?php esc_html_e( 'Give only the biggest gift reached', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
								<option value="all" <?php selected( $s['mode'], 'all' ); ?>><?php esc_html_e( 'Give every gift reached', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Applies to cart-amount offers. Example: offers at ₹5,000 and ₹10,000 — a ₹12,000 cart gets only the ₹10,000 gift, or both gifts. "Buy a product" and "number of items" offers are always given when their condition is met.', 'cartspark-gift-rules-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Cart amount to check', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
						<td>
							<select name="basis">
								<option value="after_discount" <?php selected( $s['basis'], 'after_discount' ); ?>><?php esc_html_e( 'Subtotal after coupon discounts', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
								<option value="before_discount" <?php selected( $s['basis'], 'before_discount' ); ?>><?php esc_html_e( 'Subtotal before coupon discounts', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Shipping is never counted. The gift itself is ₹0 so it never counts either.', 'cartspark-gift-rules-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Cart messages', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="show_progress" value="yes" <?php checked( $s['show_progress'], 'yes' ); ?> /> <?php esc_html_e( 'Show "add ₹X more" and "gift unlocked" messages on cart and checkout', 'cartspark-gift-rules-for-woocommerce' ); ?></label>
							<p><input type="text" class="large-text" name="progress_text" value="<?php echo esc_attr( $s['progress_text'] ); ?>" /></p>
							<p><input type="text" class="large-text" name="qualified_text" value="<?php echo esc_attr( $s['qualified_text'] ); ?>" /></p>
							<p class="description"><?php esc_html_e( 'Placeholders: {amount} = amount still needed, {gift} = gift name, {threshold} = offer amount.', 'cartspark-gift-rules-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Gift offers', 'cartspark-gift-rules-for-woocommerce' ); ?></h2>
				<p class="description"><?php esc_html_e( 'For each offer choose the condition: cart amount (e.g. ₹5,000 or more), buying specific products, or buying a minimum number of items (set 1 to give a gift with every order). The gift is added automatically when the condition is met and removed if it no longer is. Leave dates empty to run the offer until you switch it off.', 'cartspark-gift-rules-for-woocommerce' ); ?></p>

				<table class="widefat csgift-rules">
					<thead>
						<tr>
							<th class="csgift-col-on"><?php esc_html_e( 'On', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Offer name', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th class="csgift-col-cond"><?php esc_html_e( 'Customer gets the gift when…', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th class="csgift-col-gift"><?php esc_html_e( 'Free gift product', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th class="csgift-col-qty"><?php esc_html_e( 'Qty', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th class="csgift-col-date"><?php esc_html_e( 'Start date', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th class="csgift-col-date"><?php esc_html_e( 'End date', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Status', 'cartspark-gift-rules-for-woocommerce' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody id="csgift-rules-body">
						<?php
						foreach ( (array) $s['rules'] as $i => $rule ) {
							$this->render_row( 'e' . $i, $rule );
						}
						?>
					</tbody>
				</table>
				<p><button type="button" class="button" id="csgift-add-rule">+ <?php esc_html_e( 'Add gift offer', 'cartspark-gift-rules-for-woocommerce' ); ?></button></p>

				<?php submit_button( __( 'Save settings', 'cartspark-gift-rules-for-woocommerce' ) ); ?>
			</form>

			<script type="text/html" id="csgift-rule-template">
				<?php $this->render_row( '{{i}}', array() ); ?>
			</script>
		</div>
		<?php
	}

	private function render_row( $index, $rule ) {
		$rule     = wp_parse_args( $rule, CSGIFT_Settings::rule_defaults() );
		$name     = 'rules[' . $index . ']';
		$product  = $rule['product_id'] ? wc_get_product( $rule['product_id'] ) : null;
		$currency = html_entity_decode( get_woocommerce_currency_symbol() );
		$trigger  = $rule['trigger'];

		$status_labels = array(
			'active'      => __( 'Running', 'cartspark-gift-rules-for-woocommerce' ),
			'disabled'    => __( 'Off', 'cartspark-gift-rules-for-woocommerce' ),
			'scheduled'   => __( 'Starts later', 'cartspark-gift-rules-for-woocommerce' ),
			'expired'     => __( 'Ended', 'cartspark-gift-rules-for-woocommerce' ),
			'unavailable' => __( 'Gift out of stock / not purchasable', 'cartspark-gift-rules-for-woocommerce' ),
		);
		$status = $rule['id'] ? CSGIFT_Settings::rule_status( $rule ) : '';
		?>
		<tr class="csgift-rule">
			<td class="csgift-col-on">
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $rule['id'] ); ?>" />
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="yes" <?php checked( $rule['enabled'], 'yes' ); ?> />
			</td>
			<td><input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $rule['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Diwali offer', 'cartspark-gift-rules-for-woocommerce' ); ?>" /></td>
			<td class="csgift-col-cond">
				<select class="csgift-trigger widefat" name="<?php echo esc_attr( $name ); ?>[trigger]">
					<option value="amount" <?php selected( $trigger, 'amount' ); ?>><?php esc_html_e( 'Cart amount reaches…', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
					<option value="product" <?php selected( $trigger, 'product' ); ?>><?php esc_html_e( 'Customer buys a specific product', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
					<option value="items" <?php selected( $trigger, 'items' ); ?>><?php esc_html_e( 'Customer buys any products (number of items)', 'cartspark-gift-rules-for-woocommerce' ); ?></option>
				</select>

				<div class="csgift-cond csgift-cond-amount">
					<label><?php /* translators: %s currency symbol */ printf( esc_html__( 'Minimum amount (%s)', 'cartspark-gift-rules-for-woocommerce' ), esc_html( $currency ) ); ?>
						<input type="number" class="widefat" min="0" step="0.01" name="<?php echo esc_attr( $name ); ?>[threshold]" value="<?php echo $rule['threshold'] ? esc_attr( $rule['threshold'] ) : ''; ?>" placeholder="5000" />
					</label>
				</div>

				<div class="csgift-cond csgift-cond-product">
					<label><?php esc_html_e( 'Products to buy (any of these)', 'cartspark-gift-rules-for-woocommerce' ); ?></label>
					<select class="wc-product-search" multiple="multiple" style="width:100%" name="<?php echo esc_attr( $name ); ?>[trigger_products][]" data-placeholder="<?php esc_attr_e( 'Search for products…', 'cartspark-gift-rules-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products_and_variations">
						<?php
						foreach ( (array) $rule['trigger_products'] as $tp_id ) {
							$tp = wc_get_product( $tp_id );
							if ( $tp ) {
								echo '<option value="' . esc_attr( $tp->get_id() ) . '" selected="selected">' . esc_html( wp_strip_all_tags( $tp->get_formatted_name() ) ) . '</option>';
							}
						}
						?>
					</select>
				</div>

				<div class="csgift-cond csgift-cond-product csgift-cond-items">
					<label><?php esc_html_e( 'Minimum quantity bought', 'cartspark-gift-rules-for-woocommerce' ); ?>
						<input type="number" class="small-text" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[min_qty]" value="<?php echo esc_attr( max( 1, (int) $rule['min_qty'] ) ); ?>" />
					</label>
					<p class="description csgift-cond csgift-cond-items"><?php esc_html_e( '1 = every order gets the gift, even with just one product.', 'cartspark-gift-rules-for-woocommerce' ); ?></p>
				</div>
			</td>
			<td class="csgift-col-gift">
				<select class="wc-product-search csgift-product" style="width:100%" name="<?php echo esc_attr( $name ); ?>[product_id]" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'cartspark-gift-rules-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
					<?php if ( $product ) : ?>
						<option value="<?php echo esc_attr( $product->get_id() ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
					<?php endif; ?>
				</select>
			</td>
			<td class="csgift-col-qty"><input type="number" class="widefat" min="1" step="1" name="<?php echo esc_attr( $name ); ?>[qty]" value="<?php echo esc_attr( $rule['qty'] ); ?>" /></td>
			<td class="csgift-col-date"><input type="date" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $rule['start'] ); ?>" /></td>
			<td class="csgift-col-date"><input type="date" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $rule['end'] ); ?>" /></td>
			<td><?php if ( $status ) : ?><span class="csgift-status csgift-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $status_labels[ $status ] ); ?></span><?php endif; ?></td>
			<td><button type="button" class="button-link-delete csgift-remove-rule" aria-label="<?php esc_attr_e( 'Remove offer', 'cartspark-gift-rules-for-woocommerce' ); ?>">&times;</button></td>
		</tr>
		<?php
	}
}
