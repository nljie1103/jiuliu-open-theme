# 0.3.1 测试说明

本包生成时完成了以下自动检查：

- 所有 PHP 文件执行 `php -l`；
- 前端 JavaScript 执行 `node --check`；
- 主题引导加载测试；
- 18 项不依赖数据库的契约测试；
- `jl_*` 函数定义/调用静态引用检查；
- 业务表引用与安装架构一致性检查；
- ZIP 完整性和 SHA-256 校验。

契约测试覆盖：金额规范化、订单状态迁移、会员续期、永久会员保护、自建支付 HMAC 签名、防篡改和基础 URL 安全判断。

## 真实环境验证（2026-07-29）

环境：Debian 13.3 amd64、PHP 8.4.16、WordPress 7.0.2、MySQL 8.4.10、InnoDB、REPEATABLE-READ、utf8mb4。

已通过：

- WordPress 官方 HTTP 安装流程与主题首次启用；
- 13 张业务表首次 `dbDelta()` 建表与重复执行；
- 33 项账户、签到、会员、内容权限、余额/积分支付、下载、库存、退款、社交和论坛测试；
- 8 个 PHP 进程同时支付同一订单，仅扣款一次、仅发放一次权益；
- 两个 PHP 进程同时争抢最后一件库存，仅一笔订单保留成功；
- 6 个 PHP 进程同时批准同一退款，仅退款一次、仅恢复一次库存；
- 自建 HMAC 支付 REST 回调真实 HTTP 请求；
- XML、GD、ZIP、Intl、BCMath、mbstring、cURL、mysqli、PDO MySQL 扩展能力。

未覆盖：支付宝、微信支付、PayPal 官方沙箱；生产数据库副本切换；多服务器分布式锁；全页面视觉截图回归。

补充 HTTP/媒体验证：

- 未登录访问短篇付费文章时，正文不出现在 HTML，只显示显式预览、手工摘要或通用隐藏提示；
- 已购买用户登录后可看到完整正文和下载区域；
- 主题设置页与九流业务后台均返回 HTTP 200；
- WordPress 媒体流程通过 GD 生成 `thumbnail`、`medium`、`medium_large`、`large`；
- WordPress `unzip_file()` 和 DOM XML 解析通过；
- 相同 REST 支付回调重复提交保持幂等，篡改金额返回 HTTP 400。
