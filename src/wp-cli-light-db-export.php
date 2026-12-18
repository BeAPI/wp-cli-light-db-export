<?php

class WP_CLI_DB_Light_Export extends WP_CLI_DB_Light_Export_Base {
	/**
	 * Maximum length, in bytes, of the table list passed to one export command.
	 *
	 * Linux limits a single argument to 128 KB (MAX_ARG_STRLEN), and the whole command is one argument of `sh -c`.
	 * The margin covers the rest of the command.
	 */
	const MAX_TABLES_LENGTH = 100000;

	/**
	 * Whether a batch already wrote to the export file during this run.
	 *
	 * @var bool
	 */
	private $file_started = false;

	/**
	 * The tables that are commonly big or contained personal data
	 *
	 **/
	private $tables_to_filter = [
		// SearchWP 3.x
		'swp_log',
		'swp_index',
		'swp_terms',

		// SearchWP 4.x
		'searchwp_index',
		'searchwp_log',

		// Redirect LOG and redirection 404
		'redirection_logs',
		'redirection_404',

		// YOP Logs
		'yop2_poll_logs',

		// WSAL
		'wsal_metadata',
		'wsal_occurrences',

		// Relevanssi LOG
		'relevanssi_log',

		// Log HTTP requests
		'lhr_log',

		// WP mail log
		'wml_entries',

		// WP Mail Logging
		'wpml_mails',

		// Postmark
		'postmark_log',

		// Broken Link Checkers
		'blc_linkdata',
		'blc_postdata',
		'blc_instances',
		'blc_links',
		'blc_synch',
		'blc_filters',

		// Stream
		'stream',
		'stream_meta',

		// Audit Trail
		'audit_trail',

		// WPcerber
		'cerber_traffic',
		'cerber_log',
		'_cerber_files',
		'cerber_acl',
		'cerber_blocks',
		// Also matches cerber_lab_net, a reputation cache without personal data
		'cerber_lab',
		'cerber_lab_ip',
		'cerber_qmem',
		'cerber_uss',

		// ThirstyAffiliates
		'ta_link_clicks_meta',
		'ta_link_clicks',

		// GDPR Cookie Consent
		'cli_visitor_details',
		'cli_cookie_scan_url',

		// Complianz
		'cmplz_statistics',
		// Data requests ("Do not sell my personal data" form, premium): name and e-mail
		'cmplz_dnsmpd',

		// FacetWP
		'facetwp_cache',
		'facetwp_index',

		// Gravityforms
		'gf_entry',
		'gf_entry_meta',
		'gf_entry_notes',
		'gf_form_view',
		// Partial entries saved with "Save and Continue": field values and e-mail
		'gf_draft_submissions',

		// FormidableForms
		'frm_items',
		'frm_item_metas',

		// CF7
		'cf7dbplugin_submits',

		// WPforms
		'wpforms_entries',
		'wpforms_entry_fields',

		// WP All Export / Import
		'pmxe_exports',
		'pmxe_google_cat',
		'pmxe_posts',
		'pmxe_templates',
		'pmxi_files',
		'pmxi_history',
		'pmxi_images',
		'pmxi_imports',
		'pmxi_posts',
		'pmxi_templates',

		// Cavalcade
		'cavalcade_jobs',
		'cavalcade_logs',

		// TA links
		'ta_link_clicks',
		'ta_link_clicks_meta',

		// Yoast
		'yoast_seo_links',
		'yoast_seo_meta',

		// Matomo
		'matomo_access',
		'matomo_archive_invalidations',
		'matomo_brute_force_log',
		'matomo_changes',
		'matomo_custom_dimensions',
		'matomo_goal',
		'matomo_locks',
		'matomo_log_action',
		'matomo_log_conversion',
		'matomo_log_conversion_item',
		'matomo_log_link_visit_action',
		'matomo_log_profiling',
		'matomo_log_visit',
		'matomo_logger_message',
		'matomo_option',
		'matomo_plugin_setting',
		'matomo_privacy_logdata_anonymizations',
		'matomo_report',
		'matomo_report_subscriptions',
		'matomo_segment',
		'matomo_sequence',
		'matomo_session',
		'matomo_site',
		'matomo_site_setting',
		'matomo_site_url',
		'matomo_tracking_failure',
		'matomo_twofactor_recovery_code',
		'matomo_user',
		'matomo_user_dashboard',
		'matomo_user_language',
		'matomo_user_token_auth',
		'matomo_tagmanager_container',
		'matomo_tagmanager_container_release',
		'matomo_tagmanager_container_version',
		'matomo_tagmanager_tag',
		'matomo_tagmanager_trigger',
		'matomo_tagmanager_variable',
		'matomo_archive_',

		// WP-Rocket
		'wpr_rocket_cache',

		// ActionScheduler
		'actionscheduler_logs',

		// WooCommerce
		'woocommerce_sessions',

		// BEA Sender
		'bea_s_',

		// Simple History
		'simple_history_contexts',
		'simple_history',

		// Sugar Calendar ticketing: attendees, orders and tickets (names, e-mails, payment info)
		// Leading underscore so that unrelated tables (misc_orders, psmsc_tickets) do not match
		'_sc_attendees',
		'_sc_orders',
		'_sc_tickets',
	];

	/**
	 * Export the database without data from specified tables
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : The name of the export file
	 *
	 * [--tables-to-filter]
	 * : List of table names to export without data separated with commas, this parameter is used to add new tables to be filtered, not to redefine the default list.
	 *
	 * [--no-compress]
	 * : Allow to export without GZIP compress.gz
	 *
	 * ## EXAMPLES
	 *
	 *     wp light_db export export.sql --tables-to-filter=postmeta,posts --no-compress
	 *     wp light_db export export.sql.gz
	 *
	 * @synopsis [<file>...] [--tables-to-filter] [--no-compress]
	 */
	public function export( $positional_args, $assoc_args = [] ) {
		global $wpdb;

		$database_name = $wpdb->dbname ?? $wpdb->get_var('SELECT DATABASE();'); // fallback to querying the database if `dbname` is not defined
		if ( empty( $database_name ) ) {
			\WP_CLI::error( "Couldn't get database's name" );
		}

		/**
		 * Filename to export (required)
		 *
		 */
		$file = $positional_args[0];

		/**
		 * Get the list of tables with no-data
		 */
		$this->tables_to_filter = $this->get_tables_to_filter( $assoc_args );

		/**
		 * Get all the tables form the database
		 */
		$table_names = WP_CLI\Utils\wp_get_table_names( array(), array( 'all-tables' => true ) );

		// Views are exported last: creating a view fails while a table it reads is not imported yet.
		$view_names  = $wpdb->get_col( "SHOW FULL TABLES WHERE Table_type = 'VIEW'" );
		$table_names = array_diff( $table_names, $view_names );

		/**
		 * Get the tables with no-data and normal tables
		 */
		$no_data_tables = array_filter( $table_names, array( $this, 'extract_no_data_tables' ) );
		$table_names    = array_diff( $table_names, $no_data_tables );

		/**
		 * Init vars for stats
		 */
		$total_size     = 0;
		$total_of_lines = 0;

		foreach ( $no_data_tables as $table_name ) {
			$total_size     += $this->get_table_size( $database_name, $table_name );
			$total_of_lines += $this->get_row_count( $database_name, $table_name );
		}

		$additional_params = '--all-tablespaces --single-transaction --quick --lock-tables=false';

		WP_CLI::log( sprintf( "You are saving %d lines and %s of data", $total_of_lines, size_format( $total_size ) ) );

		WP_CLI::log( sprintf( 'Export the %d no-data tables', count( $no_data_tables ) ) );
		$this->export_tables( $no_data_tables, $file, '--no-data=true ' . $additional_params );

		WP_CLI::log( sprintf( 'Export the %d data tables', count( $table_names ) ) );
		$this->export_tables( $table_names, $file, $additional_params );

		WP_CLI::log( sprintf( 'Export the %d views', count( $view_names ) ) );
		$this->export_tables( $view_names, $file, $additional_params );

		if ( ! isset( $assoc_args['no-compress'] ) ) {
			WP_CLI::launch( 'gzip --force -9 ' . escapeshellarg( $file ), false, true );

			$file .= '.gz';
		}

		WP_CLI::success( sprintf( "Exported to '%s'", $file ) );
	}

	/**
	 * Write tables to the export file, in as many commands as needed. Stop with an error if one of them fails.
	 *
	 * The first batch of the run replaces any existing file, the next ones append to it.
	 *
	 * @param string[] $table_names
	 * @param string   $file
	 * @param string   $params Parameters of `wp db export`.
	 *
	 * @return void
	 */
	private function export_tables( $table_names, $file, $params ) {
		$batches = $this->get_table_batches( $table_names );

		foreach ( $batches as $index => $batch ) {
			$redirect           = $this->file_started ? '>>' : '>';
			$this->file_started = true;

			// stderr goes to the captured stdout, the dump itself goes to the file.
			$result = WP_CLI::runcommand(
				sprintf( 'db export - --tables=%s %s 2>&1 %s %s', implode( ',', $batch ), $params, $redirect, escapeshellarg( $file ) ),
				[
					'return'     => 'all',
					'exit_error' => false,
				]
			);

			if ( 0 !== $result->return_code ) {
				WP_CLI::error( sprintf( "Batch %d/%d failed with code %d, '%s' is incomplete: %s", $index + 1, count( $batches ), $result->return_code, $file, $result->stdout ) );
			}

			if ( '' !== $result->stdout ) {
				WP_CLI::warning( $result->stdout );
			}
		}
	}

	/**
	 * Split a list of tables into batches that fit in one command line.
	 *
	 * @param string[] $table_names
	 *
	 * @return string[][]
	 */
	private function get_table_batches( $table_names ) {
		$batches = [];
		$index   = 0;
		$length  = 0;

		foreach ( $table_names as $table_name ) {
			// `wp db export` passes each table to mysqldump between quotes, after a space.
			$table_length = strlen( $table_name ) + 3;

			if ( $length + $table_length > self::MAX_TABLES_LENGTH ) {
				$index ++;
				$length = 0;
			}

			$batches[ $index ][] = $table_name;
			$length             += $table_length;
		}

		return $batches;
	}

	/**
	 * Get all the tables with the assoc_args
	 *
	 * @param $args
	 *
	 * @return array
	 *
	 */
	private function get_tables_to_filter( $args ) {
		if ( isset( $args['tables-to-filter'] ) ) {
			$this->tables_to_filter = array_merge( $this->tables_to_filter, explode( ',', $args['tables-to-filter'] ) );
		}

		return $this->tables_to_filter;
	}

	/**
	 * Extract the tables with no-data from the array
	 *
	 * @param $table
	 *
	 * @return bool
	 *
	 */
	private function extract_no_data_tables( $table ) {
		foreach ( $this->tables_to_filter as $filter ) {
			if ( false !== strpos( $table, $filter ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the table size
	 *
	 * @param $table_name
	 *
	 * @param $database_name
	 *
	 * @return mixed
	 *
	 */
	private function get_table_size( $database_name, $table_name ) {
		global $wpdb;
		$size = $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(data_length + index_length) FROM information_schema.TABLES where table_schema = '%s' and Table_Name = '%s' GROUP BY Table_Name LIMIT 1",
			$database_name,
			$table_name
		)
		);

		return $size;
	}

	/**
	 * Get the row count for the table
	 *
	 * @param $table_name
	 *
	 * @param $database_name
	 *
	 * @return mixed
	 *
	 */
	private function get_row_count( $database_name, $table_name ) {
		global $wpdb;
		$database_name = sanitize_key( $database_name );
		$table_name    = sanitize_key( $table_name );

		return $wpdb->get_var( "SELECT count(*) FROM `{$database_name}`.`{$table_name}`" );
	}
}

WP_CLI::add_command( 'light_db', 'WP_CLI_DB_Light_Export' );
