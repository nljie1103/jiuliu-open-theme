# 兼容策略与当前覆盖

## 数据兼容

- 继续读取 `zibll_options`，提供 `_pz($key, $default)` 兼容入口；
- 读取旧 Logo、幻灯片、常见价格、会员价格、余额、积分、经验和会员字段；
- 旧已购买记录可只读授权；
- 0.4.0 新增分批迁移器：先预演，再迁移已知用户资产、会员和已支付内容权益；
- 无法确认字段含义时不迁移金额、支付渠道、退款和财务明细。

## 已确认的公开事件与 AJAX

兼容注册表记录了已实现、计划中和阻止三种状态。当前安全转接包括签到、收藏、关注、购物车、投票，以及订单创建、支付成功、关闭、退款、签到、收藏和关注事件。回答采纳事件由新论坛系统直接发出。

`initiate_pay`、`submit_order`、`admin_payment_submit` 等高风险旧接口仍为 blocked：名称存在并不等于参数、Nonce、返回结构和副作用已经确认。盲目同名注册可能造成重复扣款、越权或错误授权。

## 新扩展点

- `jl_order_created`
- `jl_order_status_changed`
- `jl_order_paid`
- `jl_order_refunded`
- `jl_account_adjusted`
- `jl_user_signed_in`
- `jl_private_message_sent`
- `jl_forum_bounty_created`
- `jl_forum_answer_adopted`
- `jl_after_sale_requested`
- `jl_after_sale_processed`
- `jl_order_shipped`

第三方支付适配器必须先验证官方签名、订单号、金额、币种和回调时间，再调用新订单状态机。
