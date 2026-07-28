<?php get_header(); ?>
<div class="jl-container jl-page-wrap"><section class="jl-card jl-panel"><div class="jl-section-heading"><h1>消息中心</h1><?php if (is_user_logged_in()) : ?><button type="button" class="jl-button jl-button--ghost" data-jl-notifications-read>全部标为已读</button><?php endif; ?></div>
<?php if (!is_user_logged_in()) : ?><p>请先登录。</p><?php else : $messages = jl_get_notifications(get_current_user_id()); ?>
<?php if (!$messages) : ?><p>暂无消息。</p><?php else : ?><div class="jl-notification-list"><?php foreach ($messages as $message) : ?><article class="jl-notification <?php echo $message['is_read'] ? '' : 'is-unread'; ?>"><h3><?php echo esc_html($message['title']); ?></h3><p><?php echo esc_html($message['content']); ?></p><small><?php echo esc_html($message['created_at']); ?></small></article><?php endforeach; ?></div><?php endif; ?>
<?php $legacy = jl_get_current_user_messages(10); if ($legacy) : ?><details><summary>旧消息表只读数据</summary><pre><?php echo esc_html(jl_json_encode($legacy)); ?></pre></details><?php endif; ?><?php endif; ?><p class="jl-action-message" aria-live="polite"></p></section></div>
<?php get_footer(); ?>
