# 兼容策略

## 已兼容

- 旧 `zibll_options` 读取；
- `_pz($key, $default)` 兼容入口；
- 旧 Logo 和首页幻灯片；
- `plate`、`forum_post`、`shop_product` 及相关分类法；
- 常见旧价格、余额、积分、经验和会员字段候选读取；
- 旧订单表的已购买只读判断；
- 旧消息表的只读显示。

## 不进行盲目同名兼容

静态接口清单只能证明某个函数、Hook 或 AJAX 名称存在，不能证明其参数、Nonce、返回结构和副作用。对下单、支付、退款、下载和账户操作，注册一个“看起来同名”的处理器可能造成重复扣款或越权。因此 0.3.0 只使用自己的 `jl_*` 接口；只有在获得完整输入输出契约并完成回归后，才会增加旧接口适配层。

## 新扩展点

- `jl_legacy_user_balance`
- `jl_legacy_user_points`
- `jl_legacy_user_experience`
- `jl_external_refund`
- `jl_order_created`
- `jl_order_status_changed`
- `jl_order_paid`
- `jl_order_refunded`
- `jl_account_adjusted`
- `jl_user_signed_in`

第三方支付适配器必须先验证官方签名和金额，再调用 `jl_mark_order_paid()`；退款适配器通过 `jl_external_refund` 返回成功结果或 `WP_Error`。
