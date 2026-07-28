<?php get_header(); ?>
<div class="jl-container jl-page-wrap"><section class="jl-card"><h1>消息中心</h1>
<?php if (!is_user_logged_in()) : ?><p>请先登录。</p><?php else : $messages = jl_get_current_user_messages(); if (!$messages) : ?><p>没有可显示的消息，或现有消息表结构尚未完成适配。</p><?php else : ?><div class="jl-table-wrap"><table class="jl-table"><tbody><?php foreach ($messages as $message) : ?><tr><td><pre><?php echo esc_html(wp_json_encode($message, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); ?></pre></td></tr><?php endforeach; ?></tbody></table></div><?php endif; endif; ?>
</section></div>
<?php get_footer(); ?>
