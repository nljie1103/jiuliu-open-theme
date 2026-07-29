<?php
/**
 * Database schema and scheduled maintenance.
 */

defined('ABSPATH') || exit;

function jl_install_schema(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $accounts = jl_db_table('accounts');
    $ledger = jl_db_table('account_ledger');
    $orders = jl_db_table('orders');
    $items = jl_db_table('order_items');
    $entitlements = jl_db_table('entitlements');
    $downloads = jl_db_table('download_tokens');
    $download_logs = jl_db_table('download_logs');
    $notifications = jl_db_table('notifications');
    $follows = jl_db_table('follows');
    $favorites = jl_db_table('favorites');
    $signins = jl_db_table('signins');
    $inventory = jl_db_table('inventory');
    $refunds = jl_db_table('refunds');
    $private_messages = jl_db_table('private_messages');
    $coupons = jl_db_table('coupons');
    $coupon_usages = jl_db_table('coupon_usages');
    $after_sales = jl_db_table('after_sales');
    $payment_attempts = jl_db_table('payment_attempts');
    $payment_events = jl_db_table('payment_events');
    $social_accounts = jl_db_table('social_accounts');
    $affiliate_relations = jl_db_table('affiliate_relations');
    $commissions = jl_db_table('commissions');
    $withdrawals = jl_db_table('withdrawals');
    $invoices = jl_db_table('invoices');
    $license_codes = jl_db_table('license_codes');
    $badges = jl_db_table('badges');
    $user_badges = jl_db_table('user_badges');
    $certifications = jl_db_table('certifications');
    $forum_memberships = jl_db_table('forum_memberships');
    $forum_reports = jl_db_table('forum_reports');
    $user_bans = jl_db_table('user_bans');
    $moderator_applications = jl_db_table('moderator_applications');
    $product_variants = jl_db_table('product_variants');
    $message_blocks = jl_db_table('message_blocks');
    $upload_sessions = jl_db_table('upload_sessions');
    $after_sale_messages = jl_db_table('after_sale_messages');
    $shipping_events = jl_db_table('shipping_events');
    $refund_allocations = jl_db_table('refund_allocations');
    $forum_metrics = jl_db_table('forum_metrics');
    $after_sale_evidence = jl_db_table('after_sale_evidence');
    $after_sale_audit = jl_db_table('after_sale_audit');
    $tracking_cache = jl_db_table('tracking_cache');
    $rate_limits = jl_db_table('rate_limits');
    $security_events = jl_db_table('security_events');
    $search_queue = jl_db_table('search_queue');
    $currency_rates = jl_db_table('currency_rates');
    $settings_snapshots = jl_db_table('settings_snapshots');
    $distributed_leases = jl_db_table('distributed_leases');
    $string_translations = jl_db_table('string_translations');

    $sql = [];
    $sql[] = "CREATE TABLE {$accounts} (
        user_id bigint(20) unsigned NOT NULL,
        balance decimal(18,2) NOT NULL DEFAULT 0.00,
        commission_balance decimal(18,2) NOT NULL DEFAULT 0.00,
        points bigint(20) NOT NULL DEFAULT 0,
        experience bigint(20) NOT NULL DEFAULT 0,
        version bigint(20) unsigned NOT NULL DEFAULT 0,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (user_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$ledger} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        asset varchar(20) NOT NULL,
        amount decimal(18,2) NOT NULL,
        balance_before decimal(18,2) NOT NULL,
        balance_after decimal(18,2) NOT NULL,
        reference_type varchar(40) NOT NULL DEFAULT '',
        reference_id bigint(20) unsigned NOT NULL DEFAULT 0,
        idempotency_key varchar(100) NOT NULL,
        note varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY idempotency_key (idempotency_key),
        KEY user_asset (user_id,asset),
        KEY reference (reference_type,reference_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$orders} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_no varchar(40) NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        order_type varchar(30) NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        currency varchar(10) NOT NULL DEFAULT 'CNY',
        settlement_currency varchar(10) NOT NULL DEFAULT 'CNY',
        exchange_rate decimal(28,12) NOT NULL DEFAULT 1.000000000000,
        settlement_subtotal decimal(18,2) NOT NULL DEFAULT 0.00,
        settlement_discount decimal(18,2) NOT NULL DEFAULT 0.00,
        settlement_total decimal(18,2) NOT NULL DEFAULT 0.00,
        rate_source varchar(60) NOT NULL DEFAULT 'base',
        rate_locked_at datetime NULL,
        subtotal decimal(18,2) NOT NULL DEFAULT 0.00,
        discount decimal(18,2) NOT NULL DEFAULT 0.00,
        total decimal(18,2) NOT NULL DEFAULT 0.00,
        points_total bigint(20) NOT NULL DEFAULT 0,
        pay_method varchar(30) NOT NULL DEFAULT '',
        provider_order_id varchar(120) NOT NULL DEFAULT '',
        subject varchar(255) NOT NULL DEFAULT '',
        object_type varchar(40) NOT NULL DEFAULT '',
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        extra longtext NULL,
        created_at datetime NOT NULL,
        expires_at datetime NULL,
        paid_at datetime NULL,
        closed_at datetime NULL,
        refunded_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY order_no (order_no),
        KEY user_status (user_id,status),
        KEY object_lookup (object_type,object_id),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$items} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        item_type varchar(30) NOT NULL,
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        title varchar(255) NOT NULL DEFAULT '',
        quantity int(10) unsigned NOT NULL DEFAULT 1,
        unit_price decimal(18,2) NOT NULL DEFAULT 0.00,
        points_price bigint(20) NOT NULL DEFAULT 0,
        total decimal(18,2) NOT NULL DEFAULT 0.00,
        extra longtext NULL,
        PRIMARY KEY  (id),
        KEY order_id (order_id),
        KEY object_lookup (item_type,object_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$entitlements} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        object_type varchar(40) NOT NULL,
        object_id bigint(20) unsigned NOT NULL,
        order_id bigint(20) unsigned NOT NULL DEFAULT 0,
        access_type varchar(30) NOT NULL DEFAULT 'purchase',
        starts_at datetime NOT NULL,
        expires_at datetime NULL,
        revoked_at datetime NULL,
        extra longtext NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY user_object_order (user_id,object_type,object_id,order_id),
        KEY access_lookup (user_id,object_type,object_id,revoked_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$downloads} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        token_hash char(64) NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        post_id bigint(20) unsigned NOT NULL,
        attachment_index int(10) unsigned NOT NULL DEFAULT 0,
        ip_hash char(64) NOT NULL,
        agent_hash char(64) NOT NULL,
        max_uses int(10) unsigned NOT NULL DEFAULT 1,
        uses int(10) unsigned NOT NULL DEFAULT 0,
        expires_at datetime NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY token_hash (token_hash),
        KEY user_post (user_id,post_id),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$download_logs} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        post_id bigint(20) unsigned NOT NULL,
        attachment_index int(10) unsigned NOT NULL DEFAULT 0,
        ip_hash char(64) NOT NULL,
        agent_hash char(64) NOT NULL,
        bytes_sent bigint(20) unsigned NOT NULL DEFAULT 0,
        file_size bigint(20) unsigned NOT NULL DEFAULT 0,
        status varchar(20) NOT NULL DEFAULT 'started',
        created_at datetime NOT NULL,
        completed_at datetime NULL,
        PRIMARY KEY  (id),
        KEY abuse_lookup (user_id,post_id,created_at),
        KEY user_status (user_id,status,created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$notifications} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
        type varchar(40) NOT NULL,
        title varchar(255) NOT NULL,
        content text NULL,
        object_type varchar(40) NOT NULL DEFAULT '',
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        is_read tinyint(1) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        read_at datetime NULL,
        PRIMARY KEY  (id),
        KEY user_read (user_id,is_read),
        KEY object_lookup (object_type,object_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$follows} (
        follower_id bigint(20) unsigned NOT NULL,
        followed_id bigint(20) unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (follower_id,followed_id),
        KEY followed_id (followed_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$favorites} (
        user_id bigint(20) unsigned NOT NULL,
        object_type varchar(40) NOT NULL,
        object_id bigint(20) unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (user_id,object_type,object_id),
        KEY object_lookup (object_type,object_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$signins} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        sign_date date NOT NULL,
        points bigint(20) NOT NULL DEFAULT 0,
        experience bigint(20) NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY user_date (user_id,sign_date)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$inventory} (
        product_id bigint(20) unsigned NOT NULL,
        stock bigint(20) NOT NULL DEFAULT -1,
        reserved bigint(20) NOT NULL DEFAULT 0,
        sold bigint(20) NOT NULL DEFAULT 0,
        version bigint(20) unsigned NOT NULL DEFAULT 0,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (product_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$refunds} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'requested',
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        reason text NULL,
        admin_note text NULL,
        provider varchar(30) NOT NULL DEFAULT '',
        provider_refund_id varchar(191) NOT NULL DEFAULT '',
        provider_payload longtext NULL,
        created_at datetime NOT NULL,
        processed_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY active_order (order_id,status),
        KEY user_status (user_id,status),
        KEY provider_refund (provider,provider_refund_id)
    ) {$charset};";


    $sql[] = "CREATE TABLE {$private_messages} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        thread_key varchar(60) NOT NULL,
        sender_id bigint(20) unsigned NOT NULL,
        recipient_id bigint(20) unsigned NOT NULL,
        content text NOT NULL,
        attachment_ids longtext NULL,
        reply_to bigint(20) unsigned NOT NULL DEFAULT 0,
        is_read tinyint(1) unsigned NOT NULL DEFAULT 0,
        deleted_by_sender tinyint(1) unsigned NOT NULL DEFAULT 0,
        deleted_by_recipient tinyint(1) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        read_at datetime NULL,
        PRIMARY KEY  (id),
        KEY thread_id (thread_key,id),
        KEY recipient_read (recipient_id,is_read),
        KEY reply_to (reply_to)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$coupons} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        code varchar(80) NOT NULL,
        type varchar(20) NOT NULL DEFAULT 'fixed',
        value decimal(18,2) NOT NULL DEFAULT 0.00,
        minimum decimal(18,2) NOT NULL DEFAULT 0.00,
        usage_limit int(10) unsigned NOT NULL DEFAULT 0,
        per_user_limit int(10) unsigned NOT NULL DEFAULT 1,
        starts_at datetime NULL,
        expires_at datetime NULL,
        enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY code (code),
        KEY active_window (enabled,starts_at,expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$coupon_usages} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        coupon_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        order_id bigint(20) unsigned NOT NULL,
        discount decimal(18,2) NOT NULL DEFAULT 0.00,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY coupon_order (coupon_id,order_id),
        KEY coupon_user (coupon_id,user_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$after_sales} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        type varchar(20) NOT NULL,
        status varchar(30) NOT NULL DEFAULT 'requested',
        reason text NULL,
        items longtext NULL,
        evidence_ids longtext NULL,
        requested_amount decimal(18,2) NOT NULL DEFAULT 0.00,
        approved_amount decimal(18,2) NOT NULL DEFAULT 0.00,
        resolution varchar(30) NOT NULL DEFAULT '',
        return_company varchar(80) NOT NULL DEFAULT '',
        return_tracking varchar(120) NOT NULL DEFAULT '',
        replacement_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
        admin_note text NULL,
        created_at datetime NOT NULL,
        updated_at datetime NULL,
        processed_at datetime NULL,
        first_response_due_at datetime NULL,
        resolve_due_at datetime NULL,
        first_responded_at datetime NULL,
        resolved_at datetime NULL,
        sla_state varchar(30) NOT NULL DEFAULT 'on_time',
        PRIMARY KEY  (id),
        KEY order_status (order_id,status),
        KEY user_status (user_id,status),
        KEY replacement_order_id (replacement_order_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$refund_allocations} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        after_sale_id bigint(20) unsigned NOT NULL,
        order_id bigint(20) unsigned NOT NULL,
        order_item_id bigint(20) unsigned NOT NULL,
        quantity int(10) unsigned NOT NULL DEFAULT 1,
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        points_amount bigint(20) NOT NULL DEFAULT 0,
        status varchar(20) NOT NULL DEFAULT 'requested',
        created_at datetime NOT NULL,
        updated_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY sale_item (after_sale_id,order_item_id),
        KEY order_item_status (order_id,order_item_id,status)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$after_sale_messages} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        after_sale_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        visibility varchar(20) NOT NULL DEFAULT 'both',
        message text NULL,
        attachment_ids longtext NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY sale_id (after_sale_id,id),
        KEY user_id (user_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$shipping_events} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        after_sale_id bigint(20) unsigned NOT NULL DEFAULT 0,
        direction varchar(30) NOT NULL,
        company varchar(80) NOT NULL DEFAULT '',
        tracking_no varchar(120) NOT NULL DEFAULT '',
        status varchar(30) NOT NULL DEFAULT 'shipped',
        note text NULL,
        actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NULL,
        PRIMARY KEY  (id),
        KEY order_id (order_id,id),
        KEY after_sale_id (after_sale_id,id),
        KEY tracking (company,tracking_no)
    ) {$charset};";



    $sql[] = "CREATE TABLE {$after_sale_evidence} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        after_sale_id bigint(20) unsigned NOT NULL,
        attachment_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        context varchar(30) NOT NULL DEFAULT 'request',
        mime_type varchar(120) NOT NULL DEFAULT '',
        file_size bigint(20) unsigned NOT NULL DEFAULT 0,
        sha256 char(64) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY sale_attachment_context (after_sale_id,attachment_id,context),
        KEY sale_id (after_sale_id,id),
        KEY attachment_id (attachment_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$after_sale_audit} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        after_sale_id bigint(20) unsigned NOT NULL,
        actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
        action varchar(80) NOT NULL,
        payload longtext NULL,
        ip_hash char(64) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY sale_id (after_sale_id,id),
        KEY action_created (action,created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$tracking_cache} (
        shipping_event_id bigint(20) unsigned NOT NULL,
        provider varchar(40) NOT NULL,
        status varchar(40) NOT NULL DEFAULT 'in_transit',
        events longtext NULL,
        raw_payload longtext NULL,
        checked_at datetime NOT NULL,
        next_check_at datetime NULL,
        PRIMARY KEY  (shipping_event_id),
        KEY next_check_at (next_check_at),
        KEY provider_status (provider,status)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$rate_limits} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        scope varchar(50) NOT NULL,
        identity_hash char(64) NOT NULL,
        window_start bigint(20) unsigned NOT NULL,
        hits int(10) unsigned NOT NULL DEFAULT 0,
        expires_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY scope_identity_window (scope,identity_hash,window_start),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$security_events} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event_type varchar(80) NOT NULL,
        severity varchar(20) NOT NULL DEFAULT 'info',
        user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        ip_hash char(64) NOT NULL DEFAULT '',
        agent_hash char(64) NOT NULL DEFAULT '',
        request_path varchar(255) NOT NULL DEFAULT '',
        context longtext NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY type_created (event_type,created_at),
        KEY severity_created (severity,created_at),
        KEY user_created (user_id,created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$search_queue} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        object_type varchar(30) NOT NULL,
        object_id bigint(20) unsigned NOT NULL,
        operation varchar(20) NOT NULL DEFAULT 'upsert',
        status varchar(20) NOT NULL DEFAULT 'pending',
        attempts int(10) unsigned NOT NULL DEFAULT 0,
        last_error text NULL,
        available_at datetime NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY object_operation (object_type,object_id,operation),
        KEY status_available (status,available_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$payment_attempts} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        gateway varchar(30) NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'created',
        request_id varchar(100) NOT NULL,
        provider_order_id varchar(160) NOT NULL DEFAULT '',
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        currency varchar(10) NOT NULL DEFAULT 'CNY',
        checkout_url text NULL,
        qr_code text NULL,
        request_payload longtext NULL,
        response_payload longtext NULL,
        expires_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY request_id (request_id),
        KEY order_gateway (order_id,gateway),
        KEY provider_lookup (gateway,provider_order_id),
        KEY status_expiry (status,expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$payment_events} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        gateway varchar(30) NOT NULL,
        event_id varchar(120) NOT NULL,
        event_type varchar(80) NOT NULL DEFAULT '',
        order_id bigint(20) unsigned NOT NULL DEFAULT 0,
        signature_valid tinyint(1) unsigned NOT NULL DEFAULT 0,
        payload longtext NULL,
        processed_at datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY gateway_event (gateway,event_id),
        KEY order_id (order_id),
        KEY created_at (created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$social_accounts} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        provider varchar(30) NOT NULL,
        provider_user_id varchar(191) NOT NULL,
        email varchar(191) NOT NULL DEFAULT '',
        display_name varchar(191) NOT NULL DEFAULT '',
        avatar_url text NULL,
        access_token_enc longtext NULL,
        refresh_token_enc longtext NULL,
        token_expires_at datetime NULL,
        profile longtext NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY provider_uid (provider,provider_user_id),
        UNIQUE KEY user_provider (user_id,provider),
        KEY email (email)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$affiliate_relations} (
        user_id bigint(20) unsigned NOT NULL,
        referrer_id bigint(20) unsigned NOT NULL,
        source varchar(80) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (user_id),
        KEY referrer_id (referrer_id)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$commissions} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        beneficiary_id bigint(20) unsigned NOT NULL,
        source_user_id bigint(20) unsigned NOT NULL,
        level tinyint(3) unsigned NOT NULL DEFAULT 1,
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        status varchar(20) NOT NULL DEFAULT 'pending',
        matures_at datetime NULL,
        paid_at datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY order_beneficiary_level (order_id,beneficiary_id,level),
        KEY beneficiary_status (beneficiary_id,status),
        KEY matures_at (matures_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$withdrawals} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        fee decimal(18,2) NOT NULL DEFAULT 0.00,
        net_amount decimal(18,2) NOT NULL DEFAULT 0.00,
        method varchar(30) NOT NULL,
        account text NULL,
        status varchar(20) NOT NULL DEFAULT 'requested',
        admin_note text NULL,
        provider_txn_id varchar(160) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        processed_at datetime NULL,
        PRIMARY KEY  (id),
        KEY user_status (user_id,status),
        KEY created_at (created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$invoices} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        type varchar(20) NOT NULL DEFAULT 'personal',
        title varchar(191) NOT NULL,
        tax_no varchar(80) NOT NULL DEFAULT '',
        email varchar(191) NOT NULL DEFAULT '',
        status varchar(20) NOT NULL DEFAULT 'requested',
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        file_url text NULL,
        admin_note text NULL,
        created_at datetime NOT NULL,
        processed_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY order_id (order_id),
        KEY user_status (user_id,status)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$license_codes} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        product_id bigint(20) unsigned NOT NULL,
        code_hash char(64) NOT NULL,
        code_cipher longtext NOT NULL,
        label varchar(80) NOT NULL DEFAULT '',
        status varchar(20) NOT NULL DEFAULT 'available',
        order_id bigint(20) unsigned NOT NULL DEFAULT 0,
        user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        assigned_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY product_code (product_id,code_hash),
        KEY product_status (product_id,status),
        KEY order_id (order_id)
    ) {$charset};";


    $sql[] = "CREATE TABLE {$badges} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        slug varchar(80) NOT NULL,
        name varchar(80) NOT NULL,
        description text NULL,
        icon varchar(32) NOT NULL DEFAULT '🏅',
        color varchar(20) NOT NULL DEFAULT '#635bff',
        criteria_type varchar(30) NOT NULL DEFAULT 'manual',
        criteria_value bigint(20) NOT NULL DEFAULT 0,
        enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
        sort_order int(10) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY slug (slug),
        KEY enabled_sort (enabled,sort_order)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$user_badges} (
        user_id bigint(20) unsigned NOT NULL,
        badge_id bigint(20) unsigned NOT NULL,
        assigned_by bigint(20) unsigned NOT NULL DEFAULT 0,
        reason varchar(255) NOT NULL DEFAULT '',
        assigned_at datetime NOT NULL,
        expires_at datetime NULL,
        PRIMARY KEY  (user_id,badge_id),
        KEY badge_id (badge_id),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$certifications} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        type varchar(30) NOT NULL,
        title varchar(120) NOT NULL,
        statement text NOT NULL,
        proof_url text NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        review_note text NULL,
        reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
        reviewed_at datetime NULL,
        expires_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY user_status (user_id,status),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$forum_memberships} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        plate_id bigint(20) unsigned NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'active',
        access_type varchar(20) NOT NULL DEFAULT 'free',
        amount decimal(18,2) NOT NULL DEFAULT 0.00,
        points bigint(20) NOT NULL DEFAULT 0,
        order_id bigint(20) unsigned NOT NULL DEFAULT 0,
        starts_at datetime NOT NULL,
        expires_at datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY user_plate (user_id,plate_id),
        KEY plate_status (plate_id,status),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$forum_reports} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        reporter_id bigint(20) unsigned NOT NULL,
        object_type varchar(30) NOT NULL,
        object_id bigint(20) unsigned NOT NULL,
        reason varchar(80) NOT NULL,
        details text NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        admin_note text NULL,
        handled_by bigint(20) unsigned NOT NULL DEFAULT 0,
        handled_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY object_status (object_type,object_id,status),
        KEY reporter_status (reporter_id,status)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$user_bans} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        scope varchar(20) NOT NULL,
        object_id bigint(20) unsigned NOT NULL DEFAULT 0,
        reason text NULL,
        status varchar(20) NOT NULL DEFAULT 'active',
        created_by bigint(20) unsigned NOT NULL DEFAULT 0,
        revoked_by bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        expires_at datetime NULL,
        revoked_at datetime NULL,
        PRIMARY KEY  (id),
        KEY user_scope (user_id,scope,status),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$moderator_applications} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        plate_id bigint(20) unsigned NOT NULL,
        statement text NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'pending',
        admin_note text NULL,
        reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
        reviewed_at datetime NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY user_plate_status (user_id,plate_id,status),
        KEY plate_status (plate_id,status)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$product_variants} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        product_id bigint(20) unsigned NOT NULL,
        sku varchar(80) NOT NULL,
        name varchar(120) NOT NULL,
        attributes longtext NULL,
        price decimal(18,2) NOT NULL DEFAULT 0.00,
        annual_price decimal(18,2) NULL,
        permanent_price decimal(18,2) NULL,
        points_price bigint(20) NOT NULL DEFAULT 0,
        stock bigint(20) NOT NULL DEFAULT -1,
        reserved bigint(20) NOT NULL DEFAULT 0,
        sold bigint(20) NOT NULL DEFAULT 0,
        image_id bigint(20) unsigned NOT NULL DEFAULT 0,
        enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
        sort_order int(10) unsigned NOT NULL DEFAULT 0,
        version bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY product_sku (product_id,sku),
        KEY product_enabled (product_id,enabled,sort_order)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$message_blocks} (
        blocker_id bigint(20) unsigned NOT NULL,
        blocked_id bigint(20) unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (blocker_id,blocked_id),
        KEY blocked_id (blocked_id)
    ) {$charset};";


    $sql[] = "CREATE TABLE {$forum_metrics} (
        post_id bigint(20) unsigned NOT NULL,
        views bigint(20) unsigned NOT NULL DEFAULT 0,
        comments bigint(20) unsigned NOT NULL DEFAULT 0,
        favorites bigint(20) unsigned NOT NULL DEFAULT 0,
        votes bigint(20) unsigned NOT NULL DEFAULT 0,
        score decimal(20,4) NOT NULL DEFAULT 0.0000,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (post_id),
        KEY score (score,updated_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$upload_sessions} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        token_hash char(64) NOT NULL,
        user_id bigint(20) unsigned NOT NULL,
        filename varchar(255) NOT NULL,
        filesize bigint(20) unsigned NOT NULL,
        chunk_size bigint(20) unsigned NOT NULL,
        total_chunks int(10) unsigned NOT NULL,
        received_chunks int(10) unsigned NOT NULL DEFAULT 0,
        status varchar(20) NOT NULL DEFAULT 'uploading',
        temp_dir text NOT NULL,
        attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NULL,
        expires_at datetime NOT NULL,
        completed_at datetime NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY token_hash (token_hash),
        KEY user_status (user_id,status),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$currency_rates} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        base_currency varchar(10) NOT NULL,
        quote_currency varchar(10) NOT NULL,
        rate decimal(28,12) NOT NULL,
        source varchar(60) NOT NULL DEFAULT 'manual',
        effective_at datetime NOT NULL,
        expires_at datetime NULL,
        created_by bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY pair_effective (base_currency,quote_currency,effective_at),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$settings_snapshots} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        label varchar(160) NOT NULL DEFAULT '',
        theme_version varchar(30) NOT NULL DEFAULT '',
        db_version varchar(30) NOT NULL DEFAULT '',
        settings longtext NOT NULL,
        modules longtext NOT NULL,
        checksum char(64) NOT NULL,
        created_by bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY created_at (created_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$distributed_leases} (
        resource_key varchar(191) NOT NULL,
        owner_token char(64) NOT NULL,
        expires_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (resource_key),
        KEY expires_at (expires_at)
    ) {$charset};";

    $sql[] = "CREATE TABLE {$string_translations} (
        locale varchar(20) NOT NULL,
        string_key varchar(191) NOT NULL,
        translated_value longtext NOT NULL,
        updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (locale,string_key),
        KEY updated_at (updated_at)
    ) {$charset};";

    foreach ($sql as $statement) {
        dbDelta($statement);
    }

    update_option('jl_db_version', JL_DB_VERSION, false);
}

function jl_maybe_install_schema(): void
{
    if (get_option('jl_db_version') !== JL_DB_VERSION) {
        jl_install_schema();
    }
}
add_action('init', 'jl_maybe_install_schema', 2);

function jl_activate_theme(): void
{
    jl_install_schema();
    if (!wp_next_scheduled('jl_hourly_maintenance')) {
        wp_schedule_event(time() + 300, 'hourly', 'jl_hourly_maintenance');
    }
    if (!wp_next_scheduled('jl_daily_maintenance')) {
        wp_schedule_event(time() + 600, 'daily', 'jl_daily_maintenance');
    }
    flush_rewrite_rules(false);
}
add_action('after_switch_theme', 'jl_activate_theme');

add_action('switch_theme', static function (): void {
    wp_clear_scheduled_hook('jl_hourly_maintenance');
    wp_clear_scheduled_hook('jl_daily_maintenance');
});

add_action('jl_hourly_maintenance', static function (): void {
    jl_close_expired_orders();
    jl_cleanup_download_tokens();
});

add_action('jl_daily_maintenance', static function (): void {
    jl_cleanup_expired_memberships();
});
