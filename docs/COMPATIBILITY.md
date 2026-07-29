# 兼容策略与当前覆盖

## 数据兼容

- 继续读取 `zibll_options`，提供 `_pz($key, $default)` 兼容入口；
- 读取旧 Logo、幻灯片、常见价格、会员价格、余额、积分、经验和会员字段；
- 旧已购买记录可只读授权；
- 分批迁移已知用户资产、会员和已支付内容权益；
- 无法确认字段含义时不迁移金额、支付渠道、退款和财务明细。

## 已确认事件与 AJAX

兼容注册表分为 `implemented`、`planned`、`blocked`。当前安全转接包括签到、收藏、关注、购物车、投票，以及订单创建、支付成功、关闭、退款、签到、收藏、关注、回答采纳和提现处理事件。

`initiate_pay`、`submit_order`、`admin_payment_submit` 等旧高风险接口仍为 blocked。新系统拥有独立安全支付入口，但在原接口的参数名、Nonce、返回 JSON 和副作用没有逐项确认前，不注册同名写操作。

## 新扩展点

- `jl_order_created` / `jl_order_status_changed` / `jl_order_paid` / `jl_order_refunded`
- `jl_payment_attempt_created` / `jl_payment_event_recorded`
- `jl_social_login` / `jl_social_account_bound` / `jl_social_account_unbound`
- `jl_account_adjusted` / `jl_user_signed_in`
- `jl_private_message_sent`
- `jl_forum_bounty_created` / `jl_forum_answer_adopted`
- `jl_after_sale_requested` / `jl_after_sale_processed` / `jl_order_shipped`
- `jl_commission_created` / `jl_withdrawal_requested` / `jl_withdrawal_processed`
- `jl_invoice_requested` / `jl_invoice_processed`

第三方支付适配器只有在官方签名、商户身份、订单号、金额、币种和时间窗口全部验证后，才能调用订单终态函数。
