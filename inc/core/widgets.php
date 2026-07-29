<?php
/** Independent widgets implemented by this project. */

defined('ABSPATH') || exit;

abstract class JL_Base_Widget extends WP_Widget
{
    public function form($instance): void
    {
        $title = (string) ($instance['title'] ?? '');
        ?><p><label>标题<input class="widefat" name="<?php echo esc_attr($this->get_field_name('title')); ?>" value="<?php echo esc_attr($title); ?>"></label></p><?php
    }

    public function update($new_instance, $old_instance): array
    {
        return ['title' => sanitize_text_field((string) ($new_instance['title'] ?? ''))];
    }

    protected function open(array $args, array $instance, string $fallback): void
    {
        echo $args['before_widget'];
        $title = (string) ($instance['title'] ?? $fallback);
        if ($title !== '') {
            echo $args['before_title'] . esc_html($title) . $args['after_title'];
        }
    }
}

class JL_Account_Widget extends JL_Base_Widget
{
    public function __construct() { parent::__construct('jl_account_widget', '九流：账户概览'); }
    public function widget($args, $instance): void { $this->open($args, $instance, '我的账户'); echo do_shortcode('[jl_account][jl_signin]'); echo $args['after_widget']; }
}

class JL_Forum_Widget extends JL_Base_Widget
{
    public function __construct() { parent::__construct('jl_forum_widget', '九流：最新论坛帖子'); }
    public function widget($args, $instance): void
    {
        $this->open($args, $instance, '论坛新帖');
        $query = new WP_Query(['post_type' => 'forum_post', 'posts_per_page' => 6, 'post_status' => 'publish']);
        echo '<ul class="jl-widget-list">';
        while ($query->have_posts()) { $query->the_post(); echo '<li><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></li>'; }
        echo '</ul>'; wp_reset_postdata(); echo $args['after_widget'];
    }
}

class JL_Membership_Widget extends JL_Base_Widget
{
    public function __construct() { parent::__construct('jl_membership_widget', '九流：会员状态'); }
    public function widget($args, $instance): void
    {
        $this->open($args, $instance, '会员');
        $membership = jl_get_membership();
        echo '<p>' . esc_html(jl_membership_label($membership)) . '</p><a class="jl-button" href="' . esc_url(home_url('/user/?tab=membership')) . '">查看会员</a>';
        echo $args['after_widget'];
    }
}

class JL_Notifications_Widget extends JL_Base_Widget
{
    public function __construct() { parent::__construct('jl_notifications_widget', '九流：消息提醒'); }
    public function widget($args, $instance): void
    {
        $this->open($args, $instance, '消息');
        if (is_user_logged_in()) {
            echo '<p>未读消息：' . esc_html((string) jl_notification_unread_count(get_current_user_id())) . '</p><a href="' . esc_url(home_url('/message/')) . '">打开消息中心</a>';
        } else { echo '<a href="' . esc_url(wp_login_url()) . '">登录查看</a>'; }
        echo $args['after_widget'];
    }
}

add_action('widgets_init', static function (): void {
    register_widget(JL_Account_Widget::class);
    register_widget(JL_Forum_Widget::class);
    register_widget(JL_Membership_Widget::class);
    register_widget(JL_Notifications_Widget::class);
});

abstract class JL_Count_Widget extends JL_Base_Widget
{
    public function form($instance): void
    {
        parent::form($instance);
        $count=max(1,(int)($instance['count']??6));
        ?><p><label>数量<input class="tiny-text" type="number" min="1" max="20" name="<?php echo esc_attr($this->get_field_name('count')); ?>" value="<?php echo esc_attr((string)$count); ?>"></label></p><?php
    }
    public function update($new_instance,$old_instance): array
    {
        return ['title'=>sanitize_text_field((string)($new_instance['title']??'')),'count'=>max(1,min(20,(int)($new_instance['count']??6)))];
    }
}

class JL_Recent_Posts_Widget extends JL_Count_Widget
{
    public function __construct(){parent::__construct('jl_recent_posts_widget','九流：文章列表');}
    public function widget($args,$instance):void{$this->open($args,$instance,'最新文章');$q=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>max(1,(int)($instance['count']??6))]);echo '<ul class="jl-widget-list">';while($q->have_posts()){$q->the_post();echo '<li><a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a><small>'.esc_html(get_the_date('m-d')).'</small></li>';}echo '</ul>';wp_reset_postdata();echo $args['after_widget'];}
}
class JL_Product_Widget extends JL_Count_Widget
{
    public function __construct(){parent::__construct('jl_product_widget','九流：商品推荐');}
    public function widget($args,$instance):void{$this->open($args,$instance,'商品推荐');$q=new WP_Query(['post_type'=>'shop_product','post_status'=>'publish','posts_per_page'=>max(1,(int)($instance['count']??4))]);echo '<ul class="jl-widget-list">';while($q->have_posts()){$q->the_post();echo '<li><a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a><b>¥'.esc_html(jl_get_product_price(get_the_ID())).'</b></li>';}echo '</ul>';wp_reset_postdata();echo $args['after_widget'];}
}
class JL_Comments_Widget extends JL_Count_Widget
{
    public function __construct(){parent::__construct('jl_comments_widget','九流：最新评论');}
    public function widget($args,$instance):void{$this->open($args,$instance,'最新评论');$rows=get_comments(['status'=>'approve','number'=>max(1,(int)($instance['count']??6))]);echo '<ul class="jl-widget-list">';foreach($rows as $row)echo '<li><a href="'.esc_url(get_comment_link($row)).'">'.esc_html(wp_trim_words($row->comment_content,12)).'</a></li>';echo '</ul>'.$args['after_widget'];}
}
class JL_Categories_Widget extends JL_Base_Widget
{
    public function __construct(){parent::__construct('jl_categories_widget','九流：分类导航');}
    public function widget($args,$instance):void{$this->open($args,$instance,'文章分类');echo '<ul class="jl-widget-list">';wp_list_categories(['title_li'=>'','show_count'=>true]);echo '</ul>'.$args['after_widget'];}
}
class JL_Tags_Widget extends JL_Base_Widget
{
    public function __construct(){parent::__construct('jl_tags_widget','九流：标签云');}
    public function widget($args,$instance):void{$this->open($args,$instance,'热门标签');wp_tag_cloud(['smallest'=>12,'largest'=>18,'unit'=>'px','number'=>35]);echo $args['after_widget'];}
}
class JL_Author_Widget extends JL_Base_Widget
{
    public function __construct(){parent::__construct('jl_author_widget','九流：作者卡片');}
    public function widget($args,$instance):void{$this->open($args,$instance,'作者');$id=is_singular()?get_post_field('post_author',get_queried_object_id()):get_current_user_id();if($id){echo '<div class="jl-widget-author">'.get_avatar($id,64).'<strong>'.esc_html(get_the_author_meta('display_name',$id)).'</strong><p>'.esc_html(get_the_author_meta('description',$id)).'</p>'.do_shortcode('[jl_follow_button user_id="'.(int)$id.'"]').'</div>';}else echo '<p>暂无作者信息。</p>';echo $args['after_widget'];}
}
class JL_Html_Widget extends JL_Base_Widget
{
    public function __construct(){parent::__construct('jl_html_widget','九流：自定义内容');}
    public function form($instance): void
    {
        parent::form($instance);
        $content = (string) ($instance['content'] ?? '');
        echo '<p><label>HTML / 短代码<textarea class="widefat" rows="8" name="'
            . esc_attr($this->get_field_name('content')) . '">'
            . esc_textarea($content)
            . '</textarea></label></p>';
    }
    public function update($new,$old):array{return ['title'=>sanitize_text_field((string)($new['title']??'')),'content'=>current_user_can('unfiltered_html')?(string)($new['content']??''):wp_kses_post((string)($new['content']??''))];}
    public function widget($args,$instance):void{$this->open($args,$instance,'');echo do_shortcode(wp_kses_post((string)($instance['content']??''))).$args['after_widget'];}
}

add_action('widgets_init',static function():void{
    register_widget(JL_Recent_Posts_Widget::class);register_widget(JL_Product_Widget::class);register_widget(JL_Comments_Widget::class);register_widget(JL_Categories_Widget::class);register_widget(JL_Tags_Widget::class);register_widget(JL_Author_Widget::class);register_widget(JL_Html_Widget::class);
});
