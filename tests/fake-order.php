<?php
/** A stand-in for WC_Order with the few methods the plugin reads. */
class Fake_Order {
	public $id;
	public $phone;
	public $first = 'Nimal';
	public $last  = 'Perera';
	public $notes = array();
	public $meta  = array();
	public $total = '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">Rs</span>&nbsp;1,500.00</bdi></span>';
	public $status = 'processing';

	public function __construct( $id, $phone = '0771234567' ) {
		$this->id    = $id;
		$this->phone = $phone;
	}

	public function get_billing_phone() {
		return $this->phone;
	}

	public function get_billing_first_name() {
		return $this->first;
	}

	public function get_billing_last_name() {
		return $this->last;
	}

	public function get_order_number() {
		return (string) $this->id;
	}

	public function get_formatted_order_total() {
		return $this->total;
	}

	public function get_currency() {
		return 'LKR';
	}

	public function get_total() {
		return '1500.00';
	}

	public function get_status() {
		return $this->status;
	}

	public function get_meta( $key ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	public function save() {}

	public function add_order_note( $note ) {
		$this->notes[] = $note;
	}
}
