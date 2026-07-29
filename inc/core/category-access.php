<?php
/** Hierarchical category access inheritance. */
defined('ABSPATH') || exit;

function jl_category_access_rule(int $post_id): array
{
    if(get_post_type($post_id)!=='post')return ['mode'=>'inherit','source'=>0];
    $terms=wp_get_post_categories($post_id,['fields'=>'all']);if(!$terms)return ['mode'=>'inherit','source'=>0];
    usort($terms,static fn($a,$b)=>count(get_ancestors($b->term_id,'category'))<=>count(get_ancestors($a->term_id,'category')));
    foreach($terms as $term){$chain=array_merge([$term->term_id],get_ancestors($term->term_id,'category'));foreach($chain as $term_id){$mode=(string)get_term_meta((int)$term_id,'_jl_access_mode',true);if($mode&&$mode!=='inherit')return ['mode'=>$mode,'source'=>(int)$term_id,'membership'=>(string)get_term_meta((int)$term_id,'_jl_membership_type',true)];}}
    return ['mode'=>'inherit','source'=>0];
}

function jl_user_can_access_category_rule(int $post_id,int $user_id): bool|null
{
    $rule=jl_category_access_rule($post_id);if($rule['mode']==='inherit')return null;
    if(user_can($user_id,'edit_post',$post_id))return true;
    return match($rule['mode']){
        'free'=>true,
        'login'=>$user_id>0,
        'certified'=>$user_id>0&&(bool)jl_get_user_certification($user_id),
        'membership'=>$user_id>0&&jl_get_membership($user_id)['active'],
        'annual'=>$user_id>0&&in_array(jl_get_membership($user_id)['type'],['annual','permanent'],true),
        'permanent'=>$user_id>0&&jl_get_membership($user_id)['type']==='permanent',
        default=>null,
    };
}

add_action('category_add_form_fields', static function (): void {
    ?>
    <div class="form-field">
        <label for="jl-category-access">九流阅读权限</label>
        <select id="jl-category-access" name="jl_category_access">
            <option value="inherit">继承/不限制</option><option value="free">公开</option><option value="login">登录后</option>
            <option value="certified">认证用户</option><option value="membership">任意会员</option>
            <option value="annual">年费或永久会员</option><option value="permanent">永久会员</option>
        </select><p>子分类未设置时自动继承最近的上级分类。</p>
    </div>
    <?php
});

add_action('category_edit_form_fields', static function (WP_Term $term): void {
    $mode = (string) get_term_meta($term->term_id, '_jl_access_mode', true) ?: 'inherit';
    ?>
    <tr class="form-field"><th><label for="jl-category-access">九流阅读权限</label></th><td>
        <select id="jl-category-access" name="jl_category_access">
            <?php foreach (['inherit'=>'继承/不限制','free'=>'公开','login'=>'登录后','certified'=>'认证用户','membership'=>'任意会员','annual'=>'年费或永久会员','permanent'=>'永久会员'] as $value=>$label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($mode, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select><p class="description">子分类未设置时自动继承最近的上级分类。</p>
    </td></tr>
    <?php
});

foreach (['created_category','edited_category'] as $hook) {
    add_action($hook, static function (int $term_id): void {
        if (!current_user_can('manage_categories')) return;
        $mode = sanitize_key((string) ($_POST['jl_category_access'] ?? 'inherit'));
        if (!in_array($mode, ['inherit','free','login','certified','membership','annual','permanent'], true)) $mode = 'inherit';
        update_term_meta($term_id, '_jl_access_mode', $mode);
    });
}

add_filter('the_posts',static function(array $posts,WP_Query $query):array{
    if(is_admin()||!$query->is_main_query()||is_singular())return $posts;$user_id=get_current_user_id();return array_values(array_filter($posts,static function($post)use($user_id){if(!$post instanceof WP_Post||$post->post_type!=='post')return true;$rule=jl_user_can_access_category_rule($post->ID,$user_id);return $rule!==false;}));
},20,2);
