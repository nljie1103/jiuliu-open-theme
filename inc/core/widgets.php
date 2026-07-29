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
