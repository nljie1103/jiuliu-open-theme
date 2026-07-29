<?php
/**
 * Multilingual content layer.
 *
 * Stores translations in post/term metadata, keeps the default WordPress
 * content canonical, and supports query or cookie based frontend locale
 * selection without requiring a proprietary translation service.
 */

defined('ABSPATH') || exit;

function jl_enabled_locales(): array
{
    $available = jl_supported_locales();
    $raw = (string) jl_get_theme_value('enabled_locales', 'zh_CN,en_US');
    $requested = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $enabled = [];
    foreach ($requested as $locale) if (isset($available[$locale])) $enabled[$locale] = $available[$locale];
    if (!$enabled) $enabled = ['zh_CN'=>$available['zh_CN'] ?? '简体中文'];
    return apply_filters('jl_enabled_locales', $enabled);
}

function jl_default_content_locale(): string
{
    $enabled = jl_enabled_locales();
    $configured = (string) jl_get_theme_value('content_default_locale', array_key_first($enabled));
    return isset($enabled[$configured]) ? $configured : (string) array_key_first($enabled);
}

function jl_content_locale(): string
{
    $enabled = jl_enabled_locales();
    $candidate = sanitize_text_field((string) ($_GET['jl_lang'] ?? ''));
    if (isset($enabled[$candidate])) return $candidate;
    $selected = jl_selected_frontend_locale();
    return isset($enabled[$selected]) ? $selected : jl_default_content_locale();
}

function jl_post_translation(int $post_id, string $locale = ''): array
{
    $locale = $locale !== '' ? $locale : jl_content_locale();
    if ($locale === jl_default_content_locale()) return [];
    $value = get_post_meta($post_id, '_jl_i18n_' . sanitize_key($locale), true);
    if (!is_array($value)) return [];
    return [
        'title'=>(string) ($value['title'] ?? ''),
        'excerpt'=>(string) ($value['excerpt'] ?? ''),
        'content'=>(string) ($value['content'] ?? ''),
        'slug'=>sanitize_title((string) ($value['slug'] ?? '')),
    ];
}

function jl_save_post_translation(int $post_id, string $locale, array $translation): void
{
    if (!isset(jl_enabled_locales()[$locale]) || $locale === jl_default_content_locale()) return;
    $clean = [
        'title'=>sanitize_text_field((string) ($translation['title'] ?? '')),
        'excerpt'=>wp_kses_post((string) ($translation['excerpt'] ?? '')),
        'content'=>wp_kses_post((string) ($translation['content'] ?? '')),
        'slug'=>sanitize_title((string) ($translation['slug'] ?? '')),
    ];
    if (implode('', $clean) === '') delete_post_meta($post_id, '_jl_i18n_' . sanitize_key($locale));
    else update_post_meta($post_id, '_jl_i18n_' . sanitize_key($locale), $clean);
    clean_post_cache($post_id);
    do_action('jl_post_translation_saved', $post_id, $locale, $clean);
}

function jl_translation_metabox(WP_Post $post): void
{
    wp_nonce_field('jl_save_translations', 'jl_translation_nonce');
    echo '<div class="jl-translation-editor">';
    foreach (jl_enabled_locales() as $locale=>$label) {
        if ($locale === jl_default_content_locale()) continue;
        $value = jl_post_translation((int) $post->ID, $locale);
        $prefix = 'jl_translation[' . esc_attr($locale) . ']';
        echo '<details class="jl-translation-panel"><summary><strong>' . esc_html($label) . '</strong> <code>' . esc_html($locale) . '</code></summary>';
        echo '<p><label>标题<br><input class="widefat" type="text" name="' . $prefix . '[title]" value="' . esc_attr($value['title'] ?? '') . '"></label></p>';
        echo '<p><label>固定链接别名<br><input class="widefat" type="text" name="' . $prefix . '[slug]" value="' . esc_attr($value['slug'] ?? '') . '"></label></p>';
        echo '<p><label>摘要<br><textarea class="widefat" rows="3" name="' . $prefix . '[excerpt]">' . esc_textarea($value['excerpt'] ?? '') . '</textarea></label></p>';
        echo '<p><label>正文<br><textarea class="widefat" rows="12" name="' . $prefix . '[content]">' . esc_textarea($value['content'] ?? '') . '</textarea></label></p>';
        echo '</details>';
    }
    echo '</div>';
}

add_action('add_meta_boxes', static function(): void {
    foreach (['post','page','forum_post','shop_product'] as $type) add_meta_box('jl-translations', '内容翻译', 'jl_translation_metabox', $type, 'normal', 'default');
}, 30);

add_action('save_post', static function(int $post_id): void {
    if (!isset($_POST['jl_translation_nonce']) || !wp_verify_nonce((string) $_POST['jl_translation_nonce'], 'jl_save_translations')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    $translations = isset($_POST['jl_translation']) && is_array($_POST['jl_translation']) ? wp_unslash($_POST['jl_translation']) : [];
    foreach (jl_enabled_locales() as $locale=>$label) {
        if ($locale === jl_default_content_locale()) continue;
        jl_save_post_translation($post_id, $locale, is_array($translations[$locale] ?? null) ? $translations[$locale] : []);
    }
}, 30);

function jl_should_translate_post(int $post_id): bool
{
    if ($post_id <= 0 || is_admin() || wp_doing_ajax() || is_feed()) return false;
    return jl_content_locale() !== jl_default_content_locale();
}

add_filter('the_title', static function(string $title, int $post_id = 0): string {
    if (!jl_should_translate_post($post_id)) return $title;
    $translation = jl_post_translation($post_id);
    return (string)($translation['title'] ?? '') !== '' ? (string)$translation['title'] : $title;
}, 20, 2);

add_filter('get_the_excerpt', static function(string $excerpt, WP_Post $post): string {
    if (!jl_should_translate_post((int) $post->ID)) return $excerpt;
    $translation = jl_post_translation((int) $post->ID);
    if ((string)($translation['excerpt'] ?? '') !== '') return (string)$translation['excerpt'];
    if ((string)($translation['content'] ?? '') !== '') return wp_trim_words(wp_strip_all_tags((string)$translation['content']), (int) jl_get_theme_value('card_excerpt_length', 90));
    return $excerpt;
}, 20, 2);

add_filter('the_content', static function(string $content): string {
    $post_id = get_the_ID();
    if (!jl_should_translate_post($post_id)) return $content;
    $translation = jl_post_translation($post_id);
    return (string)($translation['content'] ?? '') !== '' ? (string)$translation['content'] : $content;
}, 8);

function jl_term_translation(int $term_id, string $locale = ''): array
{
    $locale = $locale !== '' ? $locale : jl_content_locale();
    if ($locale === jl_default_content_locale()) return [];
    $key = '_jl_i18n_' . sanitize_key($locale);
    $value = get_term_meta($term_id, $key, true);
    return is_array($value) ? ['name'=>(string)($value['name']??''),'description'=>(string)($value['description']??'')] : [];
}

function jl_save_term_translation(int $term_id, string $locale, array $translation): void
{
    if (!isset(jl_enabled_locales()[$locale]) || $locale === jl_default_content_locale()) return;
    $clean=['name'=>sanitize_text_field((string)($translation['name']??'')),'description'=>wp_kses_post((string)($translation['description']??''))];
    $key='_jl_i18n_'.sanitize_key($locale);
    if($clean['name']===''&&$clean['description']==='')delete_term_meta($term_id,$key);else update_term_meta($term_id,$key,$clean);
    clean_term_cache($term_id);
    do_action('jl_term_translation_saved',$term_id,$locale,$clean);
}

function jl_translation_taxonomies(): array
{
    return (array) apply_filters('jl_translation_taxonomies', ['category','post_tag','forum_topic','forum_tag','shop_cat']);
}

foreach (jl_translation_taxonomies() as $taxonomy) {
    add_action($taxonomy . '_edit_form_fields', static function(WP_Term $term): void {
        foreach (jl_enabled_locales() as $locale=>$label) {
            if ($locale === jl_default_content_locale()) continue;
            $value = jl_term_translation((int) $term->term_id, $locale);
            echo '<tr class="form-field"><th><label>' . esc_html($label) . ' 名称</label></th><td><input type="text" name="jl_term_i18n[' . esc_attr($locale) . '][name]" value="' . esc_attr($value['name'] ?? '') . '"><p><textarea rows="3" name="jl_term_i18n[' . esc_attr($locale) . '][description]">' . esc_textarea($value['description'] ?? '') . '</textarea></p></td></tr>';
        }
        wp_nonce_field('jl_term_i18n', 'jl_term_i18n_nonce');
    });
    add_action('edited_' . $taxonomy, static function(int $term_id): void {
        if (!isset($_POST['jl_term_i18n_nonce']) || !wp_verify_nonce((string) $_POST['jl_term_i18n_nonce'], 'jl_term_i18n') || !current_user_can('manage_categories')) return;
        $values = isset($_POST['jl_term_i18n']) && is_array($_POST['jl_term_i18n']) ? wp_unslash($_POST['jl_term_i18n']) : [];
        foreach (jl_enabled_locales() as $locale=>$label) {
            if ($locale === jl_default_content_locale()) continue;
            $row = is_array($values[$locale] ?? null) ? $values[$locale] : [];
            $clean = ['name'=>sanitize_text_field((string)($row['name']??'')),'description'=>wp_kses_post((string)($row['description']??''))];
            jl_save_term_translation($term_id,$locale,$clean);
        }
    });
}

add_filter('get_term', static function($term) {
    if (!$term instanceof WP_Term || is_admin() || jl_content_locale() === jl_default_content_locale()) return $term;
    $translation = jl_term_translation((int) $term->term_id);
    if (($translation['name'] ?? '') !== '') $term->name = $translation['name'];
    if (($translation['description'] ?? '') !== '') $term->description = $translation['description'];
    return $term;
}, 20);


function jl_database_string_translation(string $locale,string $key): string
{
    global $wpdb;static $cache=[];$cache_key=$locale.'|'.$key;if(array_key_exists($cache_key,$cache))return $cache[$cache_key];
    $value=$wpdb->get_var($wpdb->prepare('SELECT translated_value FROM '.jl_db_table('string_translations').' WHERE locale=%s AND string_key=%s',$locale,$key));
    return $cache[$cache_key]=is_string($value)?$value:'';
}

function jl_set_database_string_translation(string $locale,string $key,string $value): true|WP_Error
{
    if(!isset(jl_supported_locales()[$locale])||!preg_match('/^[a-z0-9_.-]{1,191}$/i',$key))return new WP_Error('jl_string_translation_invalid','语言或字符串键无效。');
    global $wpdb;$value=wp_kses_post($value);$table=jl_db_table('string_translations');
    if($value===''){$wpdb->delete($table,['locale'=>$locale,'string_key'=>$key],['%s','%s']);return true;}
    $ok=$wpdb->query($wpdb->prepare("INSERT INTO {$table} (locale,string_key,translated_value,updated_by,updated_at) VALUES (%s,%s,%s,%d,%s) ON DUPLICATE KEY UPDATE translated_value=VALUES(translated_value),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)",$locale,$key,$value,get_current_user_id(),jl_now_mysql()));
    return $ok!==false?true:new WP_Error('jl_string_translation_save','界面翻译保存失败。');
}

function jl_core_string_catalog(): array
{
    return [
        'en_US'=>[
            'search'=>'Search','latest'=>'Latest','recommended'=>'Recommended','hot'=>'Hot','unanswered'=>'Unanswered',
            'shop'=>'Shop','community'=>'Community','user_center'=>'User center','cart'=>'Cart','messages'=>'Messages',
            'login'=>'Log in','logout'=>'Log out','submit'=>'Submit','download'=>'Secure download','buy'=>'Buy now',
            'language'=>'Language','all'=>'All','empty'=>'Nothing here yet','read_more'=>'Read more','orders'=>'Orders',
        ],
        'ja'=>[
            'search'=>'検索','latest'=>'最新','recommended'=>'おすすめ','hot'=>'人気','unanswered'=>'未回答',
            'shop'=>'ショップ','community'=>'コミュニティ','user_center'=>'ユーザーセンター','cart'=>'カート','messages'=>'メッセージ',
            'login'=>'ログイン','logout'=>'ログアウト','submit'=>'投稿','download'=>'安全にダウンロード','buy'=>'今すぐ購入',
            'language'=>'言語','all'=>'すべて','empty'=>'まだ内容がありません','read_more'=>'続きを読む','orders'=>'注文',
        ],
    ];
}

function jl_tr(string $key, string $fallback = ''): string
{
    $locale = jl_content_locale();
    $database = jl_database_string_translation($locale,$key);
    if ($database !== '') return $database;
    $custom = get_option('jl_string_translations', []);
    if (is_array($custom) && isset($custom[$locale][$key]) && is_string($custom[$locale][$key]) && $custom[$locale][$key] !== '') return $custom[$locale][$key];
    $catalog = jl_core_string_catalog();
    $value = (string) ($catalog[$locale][$key] ?? $fallback);
    return (string) apply_filters('jl_translation_string', $value !== '' ? $value : $key, $key, $locale);
}

add_action('wp_head', static function(): void {
    if (!is_singular() && !is_home() && !is_archive()) return;
    foreach (jl_enabled_locales() as $locale=>$label) {
        $url = add_query_arg('jl_lang', rawurlencode($locale), jl_current_url());
        echo '<link rel="alternate" hreflang="' . esc_attr(str_replace('_','-',$locale)) . '" href="' . esc_url($url) . '">' . "\n";
    }
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url(remove_query_arg('jl_lang', jl_current_url())) . '">' . "\n";
}, 8);

add_filter('jl_theme_settings_schema', static function(array $schema): array {
    if (!isset($schema['internationalization'])) $schema['internationalization']=['title'=>'语言与内容翻译','fields'=>[]];
    $schema['internationalization']['fields'] = array_merge([
        'enabled_locales'=>['label'=>'启用语言（逗号分隔）','type'=>'text','default'=>'zh_CN,en_US'],
        'content_default_locale'=>['label'=>'内容默认语言','type'=>'select','default'=>'zh_CN','options'=>jl_supported_locales()],
        'language_url_strategy'=>['label'=>'语言选择策略','type'=>'select','default'=>'query','options'=>['query'=>'URL 参数（利于分享与 SEO）','cookie'=>'Cookie（保持界面偏好）']],
    ], (array) ($schema['internationalization']['fields'] ?? []));
    return $schema;
});
