# 奖品管理系统现状报告（2025-10-07）

文档勾连（2025-10-07）：
- 执行里程碑：`/docs/prize_system_workplan_20251007.md`
- 改造计划书：`/docs/奖品与价池系统改造计划书.md`
- 阶段边界：本报告为只读结论基线；实施阶段请以《执行里程碑》推进并接受评审与测试验证。

> 说明：本报告严格遵守只读与本地分析约束，未改动数据库结构与后端保存逻辑，所有结论基于代码引用、控制器/服务层实现与前端调用点的静态审阅。部分字段的类型/默认值基于典型 ThinkPHP/业务约定推断，必要处已注明“推断”。

## 一、数据库结构

以下为目标表的字段梳理与实际引用情况（含逻辑关联与疑似冗余字段标注）。

### 1）fa_prize（奖品）

| 字段名 | 类型 | 是否为空 | 默认值 | 备注 |
|---|---|---|---|---|
| id | int(11) | 否 | 自动递增 | 主键 |
| prize_name | varchar(255) | 否 | 无 | 奖品名称（代码多处 like 检索） |
| supplier | varchar(255) | 是 | NULL | 供应商名称（PrizeService 里支持 like 检索） |
| activity_price | decimal(10,2) | 否 | 0.00 | 活动价（用于自动价池分配与前端预览） |
| random_probability | decimal(10,2) | 是 | 0.00 | 随机概率（前端展示列） |
| stock_probability | decimal(10,2) | 是 | 0.00 | 库存概率（前端展示列） |
| status | tinyint(1) | 否 | 1 | 启用/禁用（前端检索与展示） |
| supplier_user_id | int(11) | 是 | 0 | 供应商用户ID（权限过滤用） |
| merchant_user_id | int(11) | 是 | 0 | 商家用户ID（权限过滤用） |
| profit_config_id | int(11) | 是 | 0 | 逻辑关联：分润配置ID（PrizeService 支持按该字段筛选） |
| price_pool | int(11) | 是 | 0 | 逻辑关联：价格池ID，实为 profit_config.id（Prize/PricePoolService 自动分配） |
| price_pool_text | varchar(255) | 是 | NULL | 冗余/展示：前端显示的“价格池标签”（建议视为冗余） |
| price_range | varchar(64) | 是 | NULL | 冗余/展示：价格区间标签（前端预览使用，建议视为冗余） |
| source_prize_id | int(11) | 是 | 0 | 逻辑关联：副本来源奖品ID（商家“使用奖品”时的溯源） |
| quantity | int(11) | 是 | 0 | 库存数量（前端数据列出现） |
| sort | int(11) | 是 | 0 | 排序（前端列表） |
| type | varchar(32) | 是 | 'supplier' | 业务类型（供应商/商家）—推断 |
| is_depleted | tinyint(1) | 是 | 0 | 是否售罄—推断（列表数据中出现） |
| createtime | int(11) | 是 | 0 | 创建时间（前端展示） |
| updatetime | int(11) | 是 | 0 | 更新时间—推断 |

- 逻辑关联字段：`profit_config_id`、`price_pool`、`source_prize_id`。
- 冗余展示字段：`price_pool_text`、`price_range`（用于展示“产品分类/价格池标签”与区间预览）。

### 2）fa_profit_config（分润配置 / 价格池配置）

| 字段名 | 类型 | 是否为空 | 默认值 | 备注 |
|---|---|---|---|---|
| id | int(11) | 否 | 自动递增 | 主键 |
| config_name | varchar(255) | 否 | 无 | 配置名称（显示为价格池名称） |
| lottery_amount | decimal(10,2) | 否 | 0.00 | 抽奖金额（用于按“活动价”自动归槽） |
| status | tinyint(1) | 否 | 1 | 启用状态（仅启用项参与归槽） |
| config_data | longtext/json | 是 | NULL | 奖池配置明细（设备按金额解析奖品明细） |
| createtime | int(11) | 是 | 0 | 创建时间—推断 |
| updatetime | int(11) | 是 | 0 | 更新时间—推断 |

- 作为“价池”的事实来源：代码明确以 `profit_config` 表作为价格池配置集合（PricePoolService / PrizeService）。

### 3）fa_profit_price_pool（价格池主表）

- 结论：未检出该表或其引用。代码将“价格池”直接映射至 `fa_profit_config`，不存在独立 `fa_profit_price_pool` 表的使用。

### 4）fa_device（设备）

| 字段名 | 类型 | 是否为空 | 默认值 | 备注 |
|---|---|---|---|---|
| id | int(11) | 否 | 自动递增 | 主键 |
| device_id | varchar(64) | 否 | 无 | 设备唯一编号—推断 |
| install_location | varchar(255) | 是 | NULL | 安装位置（Profitrecord 详情展示） |
| profit_config_ids | json/text | 是 | NULL | 逻辑关联：绑定的分润配置ID列表（JSON 格式） |
| status | tinyint(1) | 否 | 1 | 设备状态—推断 |
| createtime | int(11) | 是 | 0 | 创建时间—推断 |
| updatetime | int(11) | 是 | 0 | 更新时间—推断 |

- 逻辑关联字段：`profit_config_ids`（设备绑定的配置集合）。

### 5）fa_profit_detail（分润明细）

- 结论：未检出 `fa_profit_detail` 使用。系统实际使用 `fa_profit_record` 表记录分润明细。

#### fa_profit_record（实际分润明细表）

| 字段名 | 类型 | 是否为空 | 默认值 | 备注 |
|---|---|---|---|---|
| id | int(11) | 否 | 自动递增 | 主键 |
| order_id | int(11) | 否 | 0 | 订单ID（与订单核销状态联动） |
| device_id | int(11) | 否 | 0 | 设备ID |
| profit_user_id | int(11) | 否 | 0 | 分润归属用户ID |
| profit_role | varchar(64) | 否 | 无 | 分润角色（供应商/商家/代理等）—推断 |
| profit_ratio | decimal(10,4) | 否 | 0 | 分润比例—推断 |
| profit_amount | decimal(10,2) | 否 | 0.00 | 分润金额 |
| total_amount | decimal(10,2) | 否 | 0.00 | 订单总金额—推断 |
| status | enum(varchar) | 否 | 'pending' | 状态：`pending/approved/rejected/paid`（控制器筛选） |
| createtime | int(11) | 是 | 0 | 创建时间 |
| updatetime | int(11) | 是 | 0 | 更新时间—推断 |

- 说明：前端 `profitrecord.js` 与后端 `Profitrecord.php` 控制器明确以 `profit_record` 为分润明细数据源，并通过订单的 `verification_status` 推导提现可用性；`withdraw_status` 为派生字段，非数据库持久化。

---

## 二、后端控制器逻辑

以下为核心模块的文件路径与关键方法签名（基于检索与代码阅读）：

### 奖品管理（Prize）

- 文件路径：`backend/application/admin/controller/Prize.php`
- 关键方法：
  - `index`：列表页
  - `add`：新增奖品（保存时调用价池自动分配逻辑）
  - `edit`：编辑奖品
  - `getPricePoolConfigs`：获取启用中的价格池配置（即 `profit_config`）
  - `previewPricePool`：根据 `activity_price` 预览价池分配与区间标签
  - `batchUpdatePricePool`：批量更新奖品的价池（只读阶段不触发）

- 相关服务：`backend/application/common/library/PrizeService.php`
  - `getPrizeList`：奖品列表（联查 `fa_profit_config` 获取 `price_pool_name/price_pool_amount` 并输出 `price_pool_display`）
  - `assignPricePool`：价池分配（调用 `PricePoolService::assignPricePool`）
  - `getPricePoolConfigs` / `getPricePoolName` / `getPriceRangeCategory`：价池相关接口
  - `applyUserPermissionFilter`：按 `supplier_user_id / merchant_user_id` 与是否管理员进行权限过滤
  - `validatePoolConfig`：奖池配置校验（round/random两模式）

### 分润配置（ProfitConfig / 价格池）

- 文件路径：`backend/application/admin/controller/Profitconfig.php`
- 关键方法（签名来源于控制器枚举）：
  - `index`：配置列表
  - `add`：新增配置
  - `edit`：编辑配置
  - 说明：配置项即“价格池”，核心字段为 `config_name / lottery_amount / status / config_data`。

- 价池服务：`backend/application/common/service/PricePoolService.php`
  - `assignPricePool($activityPrice)`：规则为“选择抽奖金额 ≥ 活动价 的最小配置”
  - `getPricePoolConfigs()`：按金额升序返回启用配置
  - `getPricePoolName($id)`：取配置名称
  - `getPriceRangeCategory($activityPrice)`：返回低/中/高价区间标签（用于前端展示）

### 设备管理（Device）

- 文件路径：`backend/application/admin/controller/Device.php`
- 关键方法（签名来源于控制器枚举与代码检索）：
  - `index` / `add` / `edit`：设备基础管理
  - `profitconfig`：获取设备绑定的分润配置金额列表（解析 `profit_config_ids`）
  - `profitprizes`：按“抽奖金额”获取设备可用奖品明细（从 `profit_config.config_data` 解析）

- API 侧：
  - `backend/application/api/controller/Prizeapi.php`：设备端按分润配置拉取奖品（存在 `list_fenrun` 等端点）
  - `backend/application/api/controller/Device.php`：设备相关接口（辅助）

### 级联与校验结论

- 存在 `assignPricePool` 自动归槽逻辑（服务层实现，控制器在新增/编辑流程中调用）。
- `price_pool` 与 `profit_config_id` 存在并行使用场景：
  - 列表展示与预览使用 `price_pool`（即 `profit_config.id`）。
  - 查询筛选支持 `profit_config_id`（PrizeService `buildWhereConditions`）。
- 未发现显式的数据库级级联校验（如外键），逻辑校验由服务层负责（启用状态、金额规则）。

---

## 三、前端逻辑调用

- 存在文件：
  - `public/assets/js/backend/prize.js`
  - `public/assets/js/backend/device.js`
  - `public/assets/js/backend/profitconfig.js`
  - 另：`public/assets/js/backend/device-prize-selector.js` 与设备选择器强相关

- 奖品新增/编辑表单
  - 活动价输入触发 AJAX：`prize.js` 在 `input[name="activity_price"]` 的 `input` 事件上调用 `prize/previewPricePool`，返回 `price_pool_id + price_pool_name + price_range_category` 供预览展示。
  - 价格池标签来源：前端展示列 `price_pool_display` 为后端拼装（`price_pool_name (¥lottery_amount)`），非纯静态文本。

- 设备“选择奖品”弹窗
  - 数据源接口：`device-prize-selector.js` 根据参数决定调用 `GET /api/prizeapi/list_fenrun`（按设备绑定配置）或 `GET /api/jiangpin/getJiangpinList`（通用奖品列表）。
  - 过滤逻辑：结合 `device_id / profit_config_id / activity_price` 等参数过滤，解析来源为 `profit_config.config_data`（金额→奖品映射）。

---

## 四、权限边界分析

- 管理员（Admin）
  - `PrizeService::applyUserPermissionFilter` 中管理员绕过权限过滤，可查看所有奖品。

- 供应商（Supplier）
  - 仅可查看/管理自身 `supplier_user_id` 所属奖品。
  - 可编辑活动价：代码未发现针对供应商角色的活动价编辑限制；在“仅本地只读”阶段不触发保存。

- 商家（Merchant）
  - 仅可查看/管理自身 `merchant_user_id` 所属奖品。
  - “使用奖品”逻辑：存在 `source_prize_id` 字段用于副本溯源，商家使用供应商奖品时会生成副本（推断自字段与移动端/接口行为）。

- 菜单/控制器权限分组
  - 不同角色基于 `auth_group` 菜单与控制器路由权限区分；代码中角色判断通过用户属性与字段过滤体现（`supplier_user_id / merchant_user_id`）。

---

## 五、潜在风险与优化方向

- 字段并行导致理解成本：`price_pool` 与 `profit_config_id` 同时存在，语义均指向 `profit_config.id`，建议统一查询/展示口径，减少歧义（本阶段仅标注，不改动）。
- 价池独立表缺失：未发现 `fa_profit_price_pool`，当前以 `profit_config` 兼任。若未来需要更细粒度的价格池管理，可在不破坏现有逻辑的前提下引入视图或只读映射（本阶段不做结构调整）。
- 冗余展示字段：`price_pool_text / price_range` 为展示型，易与真实配置混淆，建议在文档中明确“只读展示”定位。
- 分润明细表名不一致：需求提及 `fa_profit_detail`，实际为 `fa_profit_record`；建议统一术语并在页面/接口文案中保持一致（本阶段仅文档澄清）。
- 设备绑定配置的 JSON 存储：`profit_config_ids` 为 JSON，查询/维护需注意容错与解析性能；如需强约束可通过服务层校验，避免直接 SQL 写操作。

---

## 结论

- 奖品管理 → 分润配置（价池）→ 设备绑定 的主路径清晰：新增/编辑奖品时依据 `activity_price` 自动选择 `profit_config` 作为“价格池”，前端通过 `previewPricePool` 进行只读预览；设备侧根据绑定的 `profit_config_ids` 与目标金额解析可用奖品。
- 未发现对数据库结构的改动需求；本报告仅在本地以只读方式完成逻辑梳理与文件导出。