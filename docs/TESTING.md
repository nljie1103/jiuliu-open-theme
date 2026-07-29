# 0.10.0 测试说明

测试环境：Debian 13.3 amd64、PHP 8.4.16、WordPress 7.0.2、MySQL 8.4.10、InnoDB、REPEATABLE-READ、utf8mb4。

## 静态与主题引导

- 76 个 PHP 文件逐个执行 `php -l`；
- 4 个 JavaScript 文件执行 `node --check`；
- 4 份 CSS 大括号结构一致；
- 483 个 `jl_*` 函数定义，静态悬空调用为 0；
- 主题引导成功加载；
- 18/18 核心契约；
- 15/15 UI 契约；
- `eval`、`gzinflate`、`shell_exec`、`system`、`passthru`、`exec`、`proc_open`、`popen` 和 ionCube 均为 0 命中。

## 真实数据库集成

### 生产能力专项：33/33

覆盖：

- 6 张新增业务表和售后 SLA 字段；
- 持久化限流；
- 售后证据类型与归属；
- SLA、首次响应及审计；
- 通用物流 JSON 接口；
- 文章和术语多语言；
- X-Accel 安全路径映射；
- 远程 Range 分段缓存；
- Meilisearch 健康检查、索引配置和队列；
- 安全事件脱敏。

### 售后、下载和社区集成：35/35

覆盖：

- 商品购买、库存扣减、按数量部分退款；
- 换货、退货物流、确认收货、补发订单；
- 售后消息；
- 下载令牌、路径解析、Range 和额度；
- 论坛推荐分数与精选加权；
- 搜索服务未启用时安全回退；
- 新增数据表存在。

### 其他专项

- 纯积分订单退其中一项，准确返还对应积分；
- 退款终态写入 `resolved_at` 和 `sla_state=resolved`；
- 8 个并发持久化限流请求：1 个成功、7 个阻止；
- 数据库 45 张业务表全部为 InnoDB。

## 模拟外部服务

本轮使用本地独立 HTTP 服务验证了：

- 远程对象存储只返回请求的字节区间；
- 通用物流接口响应解析；
- Meilisearch 健康、配置、文档写入和删除契约。

模拟服务只能验证接口与异常处理，不能替代真实服务的中文分词、限流、证书、网络和压力测试。

## 尚需外部环境

- 真实 Nginx/Apache 大文件卸载；
- 真实对象存储及 CDN；
- 真实 Meilisearch 和中文分词；
- 支付与 OAuth 真实平台凭证；
- 第三方渗透、供应链和人工代码审计。

## 0.11.0 结算与运行专项

```bash
JL_ALLOW_DESTRUCTIVE_TESTS=1 \
JL_WP_LOAD=/path/to/wordpress/wp-load.php \
php tests/integration-operations.php
```

覆盖汇率历史、订单结算快照、支付金额校验、分布式租约、配置快照、数据库译文、S3 SigV4、对象存储白名单和系统健康检查。测试会创建用户、商品和订单，只能在隔离数据库执行。
