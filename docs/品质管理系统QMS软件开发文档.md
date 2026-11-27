品质管理系统（QMS）

软件详细开发文档

——面向两名开发协作的标准开发与设计说明书——

| 文档名称 | 品质管理系统（QMS）软件开发文档 |
| --- | --- |
| 文档版本 | V1.0 |
| 技术栈 | PHP 8.0 · ThinkPHP 8 · MySQL 8.0 · uni-app · Vue 3 |
| 接口规范 | 参照本地财务系统接口规范 |
| 编制人 | 项目经理（PM） |
| 文档状态 | 评审稿 / 开发基线 |
| 编制日期 | 2026-11 |

# 文档修订记录

表 0-1  修订记录

| 版本 | 日期 | 修订人 | 修订说明 |
| --- | --- | --- | --- |
| V0.1 | 2026-11-20 | PM | 搭建文档框架、梳理需求与总体架构 |
| V0.9 | 2026-11-25 | PM | 完成数据库设计、接口设计与模块设计初稿 |
| V1.0 | 2026-11-27 | PM | 补充分工、测试、部署与附录，形成开发基线 |

# 目录

以下为本文档章节结构概览（Word 打开后可另行插入带页码的自动目录）。

1  文档概述

1.1  编写目的

1.2  适用范围

1.3  术语与缩写

1.4  参考资料

1.5  文档约定

2  需求分析

2.1  项目背景与目标

2.2  业务范围与用户角色

2.3  功能需求

2.4  非功能需求

3  总体架构设计

3.1  技术选型

3.2  系统总体架构

3.3  后端分层与目录结构

3.4  部署架构与环境

4  数据流与业务流程设计

4.1  数据流图

4.2  核心业务流程

4.3  关键状态机

5  功能模块设计

5.1  典型模块设计说明

6  接口设计规范

6.1  通用规范（参照财务系统）

6.2  错误码约定

6.3  接口清单

6.4  关键接口示例

6.5  前端请求封装约定

7  数据库设计

7.1  设计规范与约定

7.2  数据表清单

7.3  核心表结构详细设计

7.4  ER 图（核心实体关系）

7.5  索引与性能设计

7.6  初始化数据与字典

8  前端设计

8.1  技术栈与工程结构

8.2  页面清单（主要）

8.3  组件与交互规范

8.4  状态管理与请求封装

9  安全设计

10  开发协作与分工

10.1  团队与角色

10.2  两人分工方案（模块纵向切分）

10.3  协作流程（接口先行 / 契约驱动）

10.4  代码与版本规范

10.5  里程碑与迭代计划

11  测试与验收

11.1  测试策略

11.2  测试用例示例

11.3  验收标准

12  部署与运维

12.1  环境清单

12.2  部署步骤

12.3  运维与备份

13  附录

13.1  命名规范汇总

13.2  代表表建表语句（节选）

13.3  需求—模块—表 追踪矩阵

# 1  文档概述

## 1.1  编写目的

本文档面向“品质管理系统（QMS）”的研发落地，作为需求理解、系统设计、开发实现与协作分工的统一依据。文档将需求方提供的品质职能清单（品质检验 QC 与品质工程师 QE）转化为可开发的功能模块、数据模型与接口契约，使两名开发人员能够按模块并行开发、稳定集成，并作为测试与验收的标准基线。

## 1.2  适用范围

适用于本系统的架构设计、前后端开发、数据库建设、联调测试、上线部署与后续迭代；读者包括项目经理、后端/前端开发工程师、测试工程师与实施运维人员。

## 1.3  术语与缩写

表 1-1  术语与缩写

| 缩写/术语 | 英文全称 | 说明 |
| --- | --- | --- |
| QMS | Quality Management System | 品质管理系统 |
| IQC | Incoming Quality Control | 来料检验 |
| IPQC | In-Process Quality Control | 制程巡检 |
| FQC | Final Quality Control | 成品最终检验 |
| OQC | Outgoing Quality Control | 出货检验 |
| QE | Quality Engineer | 品质工程师 |
| SIP | Standard Inspection Procedure | 检验标准作业指导书 |
| NCR | Non-Conformance Report | 不合格品报告单 |
| MRB | Material Review Board | 物料评审委员会（不合格评审） |
| 8D | Eight Disciplines | 八步法问题解决报告 |
| CAPA | Corrective & Preventive Action | 纠正与预防措施 |
| NPI | New Product Introduction | 新产品导入 |
| AQL | Acceptable Quality Limit | 允收质量水平 |
| PFMEA | Process FMEA | 过程失效模式与影响分析 |

## 1.4  参考资料

• 需求方提供的《品质检验 QC 职能清单》《品质工程师 QE 职能清单》（两份需求截图）。

• 本地财务系统《接口清单》《数据库设计》《架构说明》——作为接口规范与工程规范的参照基线。

• GB/T 2828.1 抽样检验标准；8D 问题解决法；ISO 9001 质量管理体系要求。

## 1.5  文档约定

• 文中所有接口统一以 /api 为前缀，示例域名省略；HTTP 状态码恒为 200，业务结果以响应体 code 表示。

• 数据库表统一以 qms\_ 前缀命名，物理库不建立外键，关系由应用层维护。

• 金额、数量等数值字段统一使用 DECIMAL，禁止使用 FLOAT/DOUBLE。

• 两名开发以“模块纵向切分 + 各自全栈”的方式协作，详见第 10 章。

# 2  需求分析

## 2.1  项目背景与目标

制造现场的品质管理横跨来料、制程、成品、客诉、实验室、体系文件与供应商等多个环节，当前多依赖纸质表单与分散的 Excel，存在数据孤岛、追溯困难、异常闭环不到位、统计滞后等问题。本项目旨在建设一套统一的品质管理系统，覆盖品质检验 QC 的全部执行职能与品质工程师 QE 的分析改进职能，实现“检验—判定—异常—整改—验证—统计”的全流程线上化、可追溯、可预警。

核心目标：

• 检验标准化：以 SIP 检验标准与抽样方案驱动检验项目、判定规则，减少人为差异。

• 过程可追溯：检验单、不良记录、NCR、8D/CAPA、供应商整改全链路关联，支持正向/反向追溯。

• 异常闭环：不合格、停线、客诉、稽核不符合项均有责任人、期限、验证与关闭机制。

• 数据可用：自动汇总良率、不良率、趋势与 KPI，支撑周报月报与预防预警。

## 2.2  业务范围与用户角色

系统覆盖品质部主导的全过程质量管理，并与 ERP/BOM、HR/组织、财务、企业微信/飞书、客户系统等外部系统集成。主要用户角色如下：

表 2-1  用户角色与职责

| 角色 | 主要职责 | 核心使用功能 |
| --- | --- | --- |
| IQC 检验员 | 来料抽检/全检、来料异常判定与反馈 | IQC 检验、来料批次、不良记录、NCR |
| IPQC 巡检员 | 首件确认、过程巡检、工艺核对、制程异常叫停 | IPQC 检验、首件、巡检、停线 |
| FQC/OQC 检验员 | 成品下线检验、出货前检验与放行 | FQC/OQC 检验、出货判定 |
| 品质工程师 QE | 根因分析、8D、客诉对接、专案改善、SIP 制定 | 客诉/8D、CAPA、实验室、NPI、SIP |
| 实验室/测试人员 | 样品可靠性/功能/尺寸测试与样品承认 | 实验室样品、测试任务、测试结果 |
| 供应商品质工程师 | 供应商考核、辅导、整改闭环 | 供应商绩效考核、供应商整改 |
| 品质主管/管理层 | 审批、KPI 看板、预警、决策 | 看板、统计报表、KPI、审批 |
| 系统管理员 | 用户、角色、权限、字典、日志维护 | 系统管理 |
| 供应商（门户） | 查看整改要求、提交整改回复（受限） | 供应商整改门户 |
| 客户（只读） | 客诉进度与品质报告查询（受限） | 客诉/报告查询 |

## 2.3  功能需求

需求来源于需求方的两份职能清单。下表将职能逐条映射到系统功能模块，作为需求追踪与验收依据。

### 2.3.1  品质检验 QC 职能（7 项）

表 2-2  QC 职能到模块映射

| 编号 | 职能 | 需求要点 | 对应模块 |
| --- | --- | --- | --- |
| QC-1 | IQC 来料检验 | 原材料、辅料、供应商来料抽检/全检；来料异常判定、反馈、跟进改善 | M04 IQC 检验 |
| QC-2 | IPQC 制程巡检 | 产线首件确认、过程巡检、工艺核对、制程异常叫停及跟进 | M05 IPQC 巡检与停线 |
| QC-3 | FQC/OQC 成品检验 | 成品下线检验、出货前检验，判定是否可以出货 | M06 FQC/OQC 检验 |
| QC-4 | 客诉 & 异常处理 | 客户投诉接收、不良分析、8D 报告、整改跟进、效果验证 | M07、M08 异常与客诉 |
| QC-5 | 实验室 / 测试 | 样品可靠性、功能、尺寸检测（三次元等），样品承认 | M09 实验室与测试 |
| QC-6 | 体系与文件 | SIP 检验标准、检验记录、不良台账、稽核、品质数据统计（良率、不良率） | M03、M10、M13 |
| QC-7 | 供应商管理 | 供应商考核、来料不良辅导、来料异常闭环 | M12 供应商质量管理 |

### 2.3.2  品质工程师 QE 职能（8 项）

表 2-3  QE 职能到模块映射

| 编号 | 职能 | 需求要点 | 对应模块 |
| --- | --- | --- | --- |
| QE-1 | 根因分析与 8D | 来料异常、制程不良、客诉不良根因分析，主导 8D、改善跟进、效果验证 | M08 客诉与 8D/CAPA |
| QE-2 | 新产品导入 NPI | NPI 阶段样品评估、试产跟进、风险识别、制定检验标准 SIP | M11 NPI、M03 SIP |
| QE-3 | 制程品质管控 | 制程能力监控、不良专案改善、良率提升 | M05、M13 品质数据 |
| QE-4 | 客户对接 | 客诉回复、客户品质报告提交、客户审核应对 | M08 客诉、M10 稽核 |
| QE-5 | 供应商品质 | 来料重大不良对接供应商、推动整改、辅导、供应商绩效评估 | M12 供应商质量管理 |
| QE-6 | 测试 & 验证 | 可靠性测试方案制定、不良复现实验、测试报告输出 | M09 实验室与测试 |
| QE-7 | 文件与标准 | SIP、控制计划、PFMEA、检验规范编制更新 | M03 SIP、M10 体系文件 |
| QE-8 | 品质数据 | 不良统计分析、周报月报、趋势监控、预防预警 | M13 品质数据与看板 |

## 2.4  非功能需求

表 2-4  非功能需求

| 类别 | 需求描述 | 指标/约束 |
| --- | --- | --- |
| 性能 | 常用列表与详情查询响应 | 常规查询 ≤ 1s，页面首屏 ≤ 2s |
| 性能 | 大报表/导出 | 异步导出，任务超时按财务系统约定 180s/900s |
| 并发 | 日常并发用户 | 支撑 ≥ 200 人在线，峰值并发 ≥ 50 |
| 可靠性 | 可用性 | 工作时间可用性 ≥ 99.5%，关键写操作具备幂等 |
| 安全 | 鉴权与权限 | 统一 Token 鉴权 + RBAC + 数据范围控制 + 审计日志 |
| 兼容 | 客户端 | Chrome/Edge 最新版；微信小程序；移动端 H5 响应式 |
| 可维护 | 分层与规范 | 严格分层（Controller/Service/Model），统一异常与日志 |
| 数据 | 存储规范 | utf8mb4、InnoDB、无物理外键、逻辑删除、审计字段齐全 |

# 3  总体架构设计

## 3.1  技术选型

表 3-1  技术选型

| 层次 | 技术选型 | 版本/说明 |
| --- | --- | --- |
| 后端语言 | PHP | 8.0 |
| 后端框架 | ThinkPHP（TP） | 8.x，分层 MVC + Service |
| 数据库 | MySQL | 8.0，InnoDB，utf8mb4 |
| 前端框架 | uni-app + Vue 3 | Vue 3 + Vite 构建，支持 H5/微信小程序 |
| 请求库 | 自封装 request.js | 统一拦截、Token、错误处理 |
| 文件存储 | 本地 storage/（可选 OSS/MinIO） | 统一登记，前端经 /storage 访问 |
| 缓存/队列 | Redis（可选）/ 数据库队列 | 报表预计算、消息通知 |

## 3.2  系统总体架构

系统采用前后端分离架构，后端遵循 ThinkPHP 8 的分层规范（Controller → Service → Model），前端基于 uni-app + Vue 3 一套代码多端发布。整体分为用户接入层、前端层、接入/网关层、后端应用层、数据存储层与外部集成层。

![](assets/image1.png)

图 3-1  品质管理系统总体架构

## 3.3  后端分层与目录结构

后端严格遵循分层职责，禁止在 Controller 中直接写复杂业务与 SQL；业务规则集中在 Service；数据访问集中在 Model。目录结构参照财务系统工程规范：

```text
{project}
├─ app/
│  ├─ controller/         # 控制器：参数接收、校验、调用 Service、组装响应
│  ├─ service/            # 业务服务：领域规则（检验判定、抽样、8D、评分、统计）
│  ├─ model/              # 模型：Db/Model 数据访问，软删除、自动时间戳
│  ├─ middleware/         # 中间件：AuthMiddleware 鉴权、权限、日志、跨域
│  ├─ validate/           # 参数验证器
│  ├─ common/             # 公共库：响应封装、编码规则、金额、文件、加解密、Excel
│  ├─ command/            # 命令行/定时任务：报表预计算、到期提醒、消息推送
│  └─ exception/          # 统一异常与错误码
├─ route/app.php          # 路由：Route::group('api')->middleware('auth')
├─ config/                # 配置：database、app、cache、filesystem
├─ public/index.php       # 入口；public/storage 软链到 storage/app
└─ storage/               # 上传文件、导出文件、日志
```

## 3.4  部署架构与环境

表 3-2  环境说明

| 环境 | 说明 | 关键配置 |
| --- | --- | --- |
| 开发环境 | 本机开发联调 | 后端 http://127.0.0.1:8000/index.php/api；前端 Dev 5175 |
| 测试环境 | 集成测试/UAT | 独立数据库、演示数据 |
| 生产环境 | 正式上线 | Nginx 反代 /api → index.php，/storage → 静态；HTTPS |

Nginx 关键转发规则（与财务系统一致）：

```nginx
location /api/  { try_files $uri $uri/ /index.php?s=$uri&$args; }
location /storage/ { root /path/to/project/public; }   # 附件与导出文件
# 上传/导出超时：fastcgi_read_timeout 180s；大任务 900s
```

# 4  数据流与业务流程设计

## 4.1  数据流图

数据流图采用分层描述：顶层上下文图界定系统与外部实体的数据交互；0 层图展开为 6 个核心处理与 7 个数据存储。

![](assets/image2.png)

图 4-1  数据流图 · 顶层（上下文图）

![](assets/image3.png)

图 4-2  数据流图 · 0 层

数据存储划分：D1 基础数据、D2 检验数据、D3 异常与客诉、D4 实验室数据、D5 文件体系、D6 供应商数据、D7 品质统计，分别对应第 7 章的表分组。

## 4.2  核心业务流程

### 4.2.1  IQC 来料检验与来料异常闭环

来料批次生成 → 匹配 SIP 与抽样方案 → 抽样/全检录入 → 自动判定 → 合格放行 / 不合格开 NCR 并隔离 → MRB 评审处置 → 反馈供应商整改 → 效果验证 → 闭环或升级考核。

![](assets/image4.png)

图 4-3  IQC 来料检验与异常闭环流程

### 4.2.2  客诉处理与 8D 改进闭环

客诉受理并分级 → 临时遏制（D3）→ 成立小组与问题描述（D1/D2）→ 根因分析（D4）→ 纠正措施与实施验证（D5/D6）→ 预防再发与横向展开（D7）→ 团队认可与关闭（D8）；验证无效须回到 D4 重新分析。

![](assets/image5.png)

图 4-4  客诉处理与 8D 改进闭环

### 4.2.3  IPQC 制程巡检与停线

按工单/产线生成巡检任务 → 首件确认（FAI）→ 过程巡检与工艺核对 → 发现异常时发起停线（记录原因、时长、审批）→ 处置与改善跟进 → 复检合格后恢复生产。

### 4.2.4  FQC/OQC 成品检验与出货放行

成品下线生成 FQC 检验单 → 按 SIP 全检/抽检 → 判定 → 出货前 OQC 抽检 → 合格生成出货放行，不合格转 NCR/返工，禁止放行未通过批次。

### 4.2.5  实验室测试与样品承认

样品登记（来源：来料/制程/客诉/NPI/送检）→ 制定测试任务（可靠性/功能/尺寸/材料）→ 录入测试结果 → 输出测试报告 → 样品承认结论。

### 4.2.6  供应商绩效与整改闭环

按周期汇总质量/交付/服务得分并评级（A/B/C/D）→ 针对来料重大不良或低评级发起整改 → 供应商回复 → 效果验证 → 关闭或纳入淘汰。

## 4.3  关键状态机

表 4-1  关键业务对象状态机

| 对象 | 状态流转 |
| --- | --- |
| 检验单 | 待检 → 检验中 → 已完成（合格/不合格/让步）→ 已关闭 |
| 来料批次 | 待检 → 检验中 → 合格 / 不合格 / 特采 |
| 不合格单 NCR | 待处理 → 评审中(MRB) → 已处置 → 已关闭 |
| 客诉单 | 待处理 → 处理中 → 已回复 → 已关闭 |
| 8D 报告 | 进行中 → 待审核 → 已关闭 |
| CAPA | 进行中 → 待验证 → 已关闭（验证有效） |
| 停线记录 | 停线中（待审批）→ 审批通过 → 已恢复 |
| 供应商整改 | 待回复 → 待验证 → 已关闭 |

# 5  功能模块设计

系统共划分 14 个功能模块。下表概述各模块职责与主要功能点，模块间通过标准接口与共享数据表协作。每个模块均遵循“列表 + 详情 + 新增/编辑 + 审批/流转 + 导出”的通用页面范式。

表 5-1  功能模块总览

| 编号 | 模块 | 职责概述 | 主要功能点 |
| --- | --- | --- | --- |
| M01 | 系统与权限管理 | 用户、角色、权限、菜单、部门、数据字典、编码规则、操作日志、附件管理 | 用户管理（增删改查、启停、重置密码）；角色管理与权限分配；菜单/按钮权限点维护；部门树维护；数据字典维护；编码规则与单号生成；操作/审计日志查询；文件上传登记 |
| M02 | 基础数据管理 | 供应商、物料、产品、客户、工序、不良代码等主数据 | 供应商档案；物料档案（含关键件标识、风险等级）；产品档案；客户档案；工序维护；不良/缺陷代码库（多级） |
| M03 | 检验标准 SIP 管理 | SIP 检验标准、检验项目、抽样方案与标准明细 | 检验项目库；抽样方案（AQL）；SIP 标准主档（版本、生效/作废）；标准明细分项（上下限、目标值、判定方式）；标准发布与引用 |
| M04 | IQC 来料检验 | 来料批次与来料检验全流程 | 来料批次登记；生成 IQC 检验单；抽样/全检录入与自动判定；不合格转 NCR；来料检验报表 |
| M05 | IPQC 制程巡检与停线 | 首件、巡检、工艺核对、停线 | 首件确认（FAI）；过程巡检记录；工艺参数核对；制程异常叫停（停线单）；停线审批与恢复 |
| M06 | FQC/OQC 成品检验 | 成品检验与出货检验放行 | FQC 成品检验单；OQC 出货检验；出货放行判定；不合格拦截与转办 |
| M07 | 不合格品与 MRB 处置 | NCR、MRB 评审、处置与 CAPA | 不合格单 NCR 开立；MRB 评审（退货/让步/返工/挑选/报废）；处置执行跟踪；CAPA 纠正预防措施 |
| M08 | 客诉与 8D/CAPA 改进 | 客户投诉、8D 报告、效果验证 | 客诉受理与分级；8D 报告（D1-D8）；客诉回复与关闭；CAPA 关联与验证 |
| M09 | 实验室与测试管理 | 样品、测试任务、结果、设备量具 | 样品登记与承认；测试任务（可靠性/功能/尺寸/材料）；测试结果录入与报告；设备/量具台账与校准提醒 |
| M10 | 体系文件与稽核管理 | SIP/PFMEA/控制计划等文件、稽核、NPI | 体系文件台账与版本；文件发布/作废；稽核计划与记录（不符合项）；NPI 项目跟进 |
| M11 | NPI 新产品导入 | 样品评估、试产、风险识别、SIP 制定 | NPI 项目建档；阶段管理（EV/DV/PV/MP）；样品评估与风险识别；试产跟进；SIP 制定关联 |
| M12 | 供应商质量管理 | 供应商考核、辅导、整改闭环 | 供应商绩效考核（质量/交付/服务）；评级与看板；供应商整改单与回复验证 |
| M13 | 品质数据统计与看板 | 良率/不良率、趋势、KPI、预警、报表 | 良率/不良率统计；趋势监控；KPI 目标与预警；看板（管理层）；周报/月报导出 |
| M14 | 报表与导出 | 各模块报表与数据导出 | 检验汇总报表；不良台账；导出 Excel（异步任务，返回 file\_path） |

## 5.1  典型模块设计说明

### 5.2.1  IQC 检验（M04）

• 页面：来料批次列表、IQC 检验开单、检验录入（按 SIP 分项录入实测值）、判定与提交、不合格转办。

• 业务规则：按物料+供应商匹配当前生效 SIP；按抽样方案计算样本量与允收/拒收数；单项判定按 LSL/USL 与判定方式（计量/计数）自动计算，整单按批判定规则汇总。

• 数据：qms\_incoming\_lot、qms\_inspection\_order、qms\_inspection\_result、qms\_defect\_record、qms\_nonconformance。

### 5.2.2  客诉与 8D（M08）

• 页面：客诉单列表、客诉登记、8D 报告编辑（D1-D8 分段保存）、回复与关闭、CAPA 关联。

• 业务规则：客诉按级别触发不同时限；需 8D 的客诉自动生成 8D 草稿；8D 关闭须通过效果验证；验证无效回到根因分析。

• 数据：qms\_complaint、qms\_8d\_report、qms\_capa。

### 5.2.3  供应商质量（M12）

• 页面：供应商考核列表、考核评分（质量/交付/服务）、评级、整改单与回复验证。

• 业务规则：总分按权重计算并映射 A/B/C/D 等级；低于阈值触发整改或预警；整改验证有效方可关闭。

• 数据：qms\_supplier\_assess、qms\_supplier\_improve。

### 5.2.4  品质数据与看板（M13）

• 页面：良率/不良率看板、趋势图、KPI 预警、报表导出。

• 业务规则：按日/周/月、按产品/工序/供应商多维汇总；与 KPI 目标比对触发预警；统计通过定时任务预计算入 qms\_quality\_stat。

• 数据：qms\_quality\_stat、qms\_kpi\_target。

# 6  接口设计规范

## 6.1  通用规范（参照财务系统）

• 接口前缀统一为 /api；开发环境基础地址 http://127.0.0.1:8000/index.php/api；生产环境由 Nginx 将 /api 转发至 index.php。

• 除登录、定时任务(cron)、OPTIONS 预检、/storage 静态访问外，所有接口均需通过 AuthMiddleware 鉴权。

• 鉴权头：Authorization: Bearer \<token\>；兼容 token: \<token\>；文件下载支持 ?token=\<token\>。

• HTTP 状态码恒为 200，业务结果由响应体 code 表达；code=0 表示成功。

• 统一响应结构：{ code, message, data, timestamp }。

• 分页请求参数 page、page\_size（最大 100）；分页响应 { list, total, page, page\_size, pagination }。

• 文件上传使用 multipart/form-data，字段名 file；导出类接口生成文件后返回 file\_path、file\_name，前端拼接为 /storage/... 访问。

• 长任务（大批量导入/导出/统计）采用异步任务，超时按 180s / 900s 约定。

统一响应示例：

```text
// 成功
{ "code": 0, "message": "success", "data": {...}, "timestamp": 1764000000 }
// 分页
{ "code": 0, "message": "success",
  "data": { "list": [...], "total": 128, "page": 1, "page_size": 20,
            "pagination": { "total_pages": 7, "has_next": true } },
  "timestamp": 1764000000 }
// 失败
{ "code": 422, "message": "参数校验失败：检验数量不能为空", "data": null, "timestamp": 1764000000 }
```

## 6.2  错误码约定

表 6-1  错误码约定

| code | 含义 | 前端处理建议 |
| --- | --- | --- |
| 0 | 成功 | 正常处理 data |
| 401 | 未登录 / Token 失效 | 跳转登录页，清除本地 token |
| 403 | 无权限 | 提示无权限，不跳转 |
| 422 | 参数校验失败 | 展示 message，定位表单字段 |
| 4004 | 资源不存在 | 提示并回列表 |
| 4009 | 业务状态不允许（如状态已关闭） | 提示并刷新数据 |
| 500 | 服务器内部错误 | 提示稍后重试，记录日志 |
| 5003 | 数据库异常 | 提示稍后重试 |

## 6.3  接口清单

以下按模块列出主要接口。完整接口（含请求/响应字段）在开发阶段以 Apifox/OpenAPI 契约维护，契约先行、双端联调，详见第 10 章协作流程。

表 6-2  接口清单（主要）

| 模块 | 方法 | 路径 | 说明 | 权限点 |
| --- | --- | --- | --- | --- |
| M01 | POST | /api/login | 登录，返回 token | public |
| M01 | POST | /api/logout | 退出登录 | login |
| M01 | GET | /api/user/info | 当前登录用户信息与权限 | login |
| M01 | GET | /api/user/list | 用户分页列表 | system:user:list |
| M01 | POST | /api/user/save | 新增/编辑用户 | system:user:save |
| M01 | POST | /api/user/delete | 删除用户（软删） | system:user:delete |
| M01 | POST | /api/user/resetPassword | 重置密码 | system:user:reset |
| M01 | GET | /api/role/list | 角色列表 | system:role:list |
| M01 | GET | /api/permission/tree | 权限/菜单树 | system:perm:list |
| M01 | POST | /api/role/permission | 分配角色权限 | system:role:grant |
| M01 | GET | /api/dept/tree | 部门树 | system:dept:list |
| M01 | GET | /api/dict/item/list | 字典项列表 | login |
| M01 | GET | /api/log/list | 操作日志列表 | system:log:list |
| M01 | POST | /api/file/upload | 文件上传(multipart, file) | login |
| M01 | GET | /api/code/next | 获取业务单号 | login |
| M02 | GET | /api/supplier/list | 供应商列表 | base:supplier:list |
| M02 | POST | /api/supplier/save | 供应商新增/编辑 | base:supplier:save |
| M02 | GET | /api/material/list | 物料列表 | base:material:list |
| M02 | POST | /api/material/save | 物料新增/编辑 | base:material:save |
| M02 | GET | /api/product/list | 产品列表 | base:product:list |
| M02 | GET | /api/customer/list | 客户列表 | base:customer:list |
| M02 | GET | /api/process/list | 工序列表 | base:process:list |
| M02 | GET | /api/defectCode/list | 不良代码列表(树) | base:defect:list |
| M03 | GET | /api/inspectionItem/list | 检验项目列表 | std:item:list |
| M03 | GET | /api/samplingPlan/list | 抽样方案列表 | std:plan:list |
| M03 | GET | /api/standard/list | SIP 标准列表 | std:sip:list |
| M03 | POST | /api/standard/save | SIP 新增/编辑(含明细) | std:sip:save |
| M03 | POST | /api/standard/publish | 发布/作废 SIP | std:sip:publish |
| M03 | GET | /api/standard/detail | SIP 详情(含明细) | std:sip:list |
| M04 | GET | /api/iqc/lot/list | 来料批次列表 | iqc:lot:list |
| M04 | POST | /api/iqc/lot/save | 来料批次登记 | iqc:lot:save |
| M04 | GET | /api/iqc/order/list | IQC 检验单列表 | iqc:order:list |
| M04 | POST | /api/iqc/order/save | IQC 开单/保存 | iqc:order:save |
| M04 | POST | /api/iqc/order/judge | 装单判定提交 | iqc:order:judge |
| M04 | POST | /api/iqc/ncr/create | 不合格转 NCR | iqc:order:judge |
| M05 | GET | /api/ipqc/order/list | IPQC 检验单列表 | ipqc:order:list |
| M05 | POST | /api/ipqc/firstArticle/save | 首件确认保存 | ipqc:fai:save |
| M05 | POST | /api/ipqc/patrol/save | 巡检记录保存 | ipqc:patrol:save |
| M05 | POST | /api/ipqc/lineStop/save | 发起停线 | ipqc:stop:save |
| M05 | POST | /api/ipqc/lineStop/approve | 停线审批 | ipqc:stop:approve |
| M05 | POST | /api/ipqc/lineStop/resume | 恢复生产 | ipqc:stop:resume |
| M06 | GET | /api/fqc/order/list | FQC 检验单列表 | fqc:order:list |
| M06 | POST | /api/fqc/order/judge | FQC 判定 | fqc:order:judge |
| M06 | GET | /api/oqc/shipment/list | 出货检验列表 | oqc:ship:list |
| M06 | POST | /api/oqc/shipment/judge | 出货放行判定 | oqc:ship:judge |
| M07 | GET | /api/ncr/list | 不合格单列表 | ncr:list |
| M07 | POST | /api/ncr/mrb | MRB 评审提交 | ncr:mrb |
| M07 | POST | /api/ncr/dispose | 处置执行 | ncr:dispose |
| M07 | GET | /api/capa/list | CAPA 列表 | capa:list |
| M07 | POST | /api/capa/save | CAPA 新增/编辑 | capa:save |
| M07 | POST | /api/capa/verify | CAPA 效果验证 | capa:verify |
| M08 | GET | /api/complaint/list | 客诉列表 | cmp:list |
| M08 | POST | /api/complaint/save | 客诉登记 | cmp:save |
| M08 | POST | /api/complaint/reply | 客诉回复 | cmp:reply |
| M08 | GET | /api/8d/list | 8D 报告列表 | d8:list |
| M08 | POST | /api/8d/save | 8D 报告保存(D1-D8) | d8:save |
| M08 | POST | /api/8d/submit | 8D 提交审核/关闭 | d8:submit |
| M09 | GET | /api/lab/sample/list | 样品列表 | lab:sample:list |
| M09 | POST | /api/lab/sample/admit | 样品承认 | lab:sample:admit |
| M09 | GET | /api/lab/task/list | 测试任务列表 | lab:task:list |
| M09 | POST | /api/lab/task/finish | 测试完成/出报告 | lab:task:finish |
| M09 | GET | /api/equipment/list | 设备/量具列表 | lab:equip:list |
| M09 | POST | /api/equipment/calibrate | 校准登记 | lab:equip:calibrate |
| M10 | GET | /api/document/list | 体系文件列表 | doc:list |
| M10 | POST | /api/document/save | 文件新增/发布 | doc:save |
| M10 | GET | /api/audit/list | 稽核记录列表 | audit:list |
| M10 | POST | /api/audit/save | 稽核记录保存 | audit:save |
| M11 | GET | /api/npi/list | NPI 项目列表 | npi:list |
| M11 | POST | /api/npi/save | NPI 项目/阶段保存 | npi:save |
| M12 | GET | /api/supplierAssess/list | 供应商考核列表 | sup:assess:list |
| M12 | POST | /api/supplierAssess/save | 考核评分保存 | sup:assess:save |
| M12 | GET | /api/supplierImprove/list | 供应商整改列表 | sup:improve:list |
| M12 | POST | /api/supplierImprove/verify | 整改验证 | sup:improve:verify |
| M13 | GET | /api/stat/yield | 良率统计 | stat:yield |
| M13 | GET | /api/stat/defect | 不良统计 | stat:defect |
| M13 | GET | /api/stat/trend | 趋势数据 | stat:trend |
| M13 | GET | /api/stat/dashboard | 看板汇总 | stat:dashboard |
| M13 | GET | /api/kpi/list | KPI 目标列表 | stat:kpi:list |
| M14 | POST | /api/report/export | 报表导出(异步, 返回 file\_path) | report:export |

## 6.4  关键接口示例

### 6.4.1  登录

```http
POST /api/login
{ "username": "iqc01", "password": "******" }
=> { "code":0, "message":"success",
     "data": { "token":"eyJhbGciOi...", "expires_in":7200,
               "user": { "id":2, "real_name":"张检验", "permissions":["iqc:order:list"] } },
     "timestamp":1764000000 }
```

### 6.4.2  IQC 判定提交

```http
POST /api/iqc/order/judge      Header: Authorization: Bearer <token>
{ "order_id": 10231,
  "results": [
    { "standard_item_id": 5001, "measured_value": "10.02", "qty_inspected": 50, "qty_defect": 0, "judge": 1 },
    { "standard_item_id": 5002, "measured_value": "10.35", "qty_inspected": 50, "qty_defect": 2, "judge": 2 }
  ],
  "result": 2, "remark": "外观轻微划伤2pcs" }
=> { "code":0, "message":"success",
     "data": { "order_no":"IQC20261127001", "result":2, "ncr_no":"NCR20261127003" },
     "timestamp":1764000000 }
```

### 6.4.3  导出

```http
POST /api/report/export   { "module":"iqc", "date_from":"2026-11-01", "date_to":"2026-11-30" }
=> { "code":0, "data": { "file_path":"/storage/export/iqc_202611.xlsx",
                         "file_name":"IQC检验汇总_202611.xlsx" }, "timestamp":1764000000 }
```

## 6.5  前端请求封装约定

• 基于 utils/request.js 统一封装：自动附加 Authorization 头与 token；统一解包 code，code≠0 抛出业务错误；401 自动跳登录。

• baseURL 通过 config.js 读取环境变量 VITE\_API\_BASE\_URL（开发/生产分离）。

• 分页、导出、上传封装为公共方法；导出统一走 download 处理 file\_path 拼接与鉴权。

# 7  数据库设计

## 7.1  设计规范与约定

• 数据库 MySQL 8.0，存储引擎 InnoDB，字符集 utf8mb4，排序规则 utf8mb4\_general\_ci。

• 表名统一小写下划线、qms\_ 前缀；字段名小写下划线；布尔/枚举用 TINYINT 并注释取值含义。

• 主键统一 id BIGINT UNSIGNED 自增；业务编码字段（\*\_code / \*\_no）建立唯一索引。

• 禁止物理外键：表间关系由应用层维护，通过唯一键与普通索引保证查询性能与数据幂等。

• 业务表统一包含审计字段 created\_at、updated\_at（自动时间戳）、deleted\_at（软删除）；涉及人工操作的表增加 created\_by、updated\_by。

• 金额/数量/比率统一 DECIMAL（金额 DECIMAL(18,4)，比率 DECIMAL(6,3)），禁止 FLOAT/DOUBLE。

• year\_month 等为 MySQL 关键字，作为列名时须使用反引号；本设计统一以 period 等替代。

• 所有可查询、可关联字段建立索引；高频组合查询建立联合索引；列表默认按 created\_at 倒序。

• 敏感字段（密码）以 bcrypt 哈希存储；不做明文与可逆加密。

## 7.2  数据表清单

### 7.2.1  系统管理

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_user | 用户表 | 用户表 |
| qms\_role | 角色表 | 角色表 |
| qms\_permission | 权限/菜单表 | 权限/菜单表 |
| qms\_user\_role | 用户角色关联 | 用户角色关联 |
| qms\_role\_permission | 角色权限关联 | 角色权限关联 |
| qms\_dept | 部门表 | 部门表 |
| qms\_dict\_type | 字典类型 | 字典类型 |
| qms\_dict\_item | 字典项 | 字典项 |
| qms\_operation\_log | 操作/审计日志 | 操作/审计日志 |
| qms\_file | 附件登记表 | 附件登记表 |
| qms\_code\_rule | 编码规则 | 编码规则 |

### 7.2.2  基础主数据

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_supplier | 供应商表 | 供应商表 |
| qms\_material | 物料表 | 物料表 |
| qms\_product | 产品表 | 产品表 |
| qms\_customer | 客户表 | 客户表 |
| qms\_process | 工序表 | 工序表 |
| qms\_defect\_code | 不良/缺陷代码表 | 不良/缺陷代码表 |

### 7.2.3  检验标准

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_inspection\_item | 检验项目表 | 检验项目表 |
| qms\_sampling\_plan | 抽样方案表 | 抽样方案表 |
| qms\_inspection\_standard | SIP 检验标准主表 | SIP 检验标准主表 |
| qms\_standard\_item | 检验标准明细 | 检验标准明细 |

### 7.2.4  检验执行

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_incoming\_lot | 来料批次表 | 来料批次表 |
| qms\_inspection\_order | 检验单表 | 检验单表 |
| qms\_inspection\_result | 检验结果明细 | 检验结果明细 |
| qms\_defect\_record | 不良记录表 | 不良记录表 |
| qms\_line\_stop | 停线记录表 | 停线记录表 |

### 7.2.5  不合格与改进

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_nonconformance | 不合格单NCR | 不合格单NCR |
| qms\_capa | 纠正预防措施CAPA | 纠正预防措施CAPA |
| qms\_complaint | 客诉单 | 客诉单 |
| qms\_8d\_report | 8D 报告 | 8D 报告 |

### 7.2.6  实验室

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_lab\_sample | 样品登记/承认 | 样品登记/承认 |
| qms\_test\_task | 测试任务 | 测试任务 |
| qms\_test\_result | 测试结果明细 | 测试结果明细 |
| qms\_equipment | 设备/量具台账 | 设备/量具台账 |

### 7.2.7  体系与文件

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_document | 体系文件台账 | 体系文件台账 |
| qms\_audit\_record | 稽核记录 | 稽核记录 |
| qms\_npi\_project | NPI 新产品导入 | NPI 新产品导入 |

### 7.2.8  供应商管理

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_supplier\_assess | 供应商绩效考核 | 供应商绩效考核 |
| qms\_supplier\_improve | 供应商整改 | 供应商整改 |

### 7.2.9  品质数据

| 表名 | 中文名 | 说明 |
| --- | --- | --- |
| qms\_quality\_stat | 品质统计表 | 品质统计表 |
| qms\_kpi\_target | KPI 目标与预警 | KPI 目标与预警 |

系统共设计 41 张数据表。完整建表脚本见随附文件 qms\_schema.sql（可直接在 MySQL 8.0 执行生成基线库）。

## 7.3  核心表结构详细设计

以下逐表给出字段定义（字段名 / 类型 / 允许空 / 默认值 / 说明 / 键）。★ 表示该表含业务审计列或软删除列。

### 7.3.1  qms\_user  用户表

表 7-1  用户表（qms\_user）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| username | VARCHAR(64) | 否 | — | 登录账号 | UQ |
| password | VARCHAR(255) | 否 | — | 密码(bcrypt哈希) | — |
| real\_name | VARCHAR(64) | 否 | — | 姓名 | — |
| dept\_id | BIGINT UNSIGNED | 是 | NULL | 部门ID | IDX |
| phone | VARCHAR(20) | 是 | NULL | 手机号 | — |
| email | VARCHAR(128) | 是 | NULL | 邮箱 | — |
| avatar | VARCHAR(255) | 是 | NULL | 头像路径 | — |
| status | TINYINT | 否 | 1 | 状态 1启用 0停用 | — |
| last\_login\_at | DATETIME | 是 | NULL | 最后登录时间 | — |
| last\_login\_ip | VARCHAR(64) | 是 | NULL | 最后登录IP | — |

### 7.3.2  qms\_role  角色表

表 7-2  角色表（qms\_role）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| role\_code | VARCHAR(64) | 否 | — | 角色编码 | UQ |
| role\_name | VARCHAR(64) | 否 | — | 角色名称 | — |
| data\_scope | TINYINT | 否 | 1 | 数据范围 1全部 2本部门 3本部门及下级 4仅本人 | — |
| sort | INT | 否 | 0 | 排序 | — |
| status | TINYINT | 否 | 1 | 状态 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.3  qms\_permission  权限/菜单表

表 7-3  权限/菜单表（qms\_permission）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| parent\_id | BIGINT UNSIGNED | 否 | 0 | 父级ID(0为顶级) | IDX |
| perm\_type | TINYINT | 否 | 1 | 类型 1菜单 2按钮/接口 | — |
| perm\_name | VARCHAR(64) | 否 | — | 名称 | — |
| perm\_code | VARCHAR(128) | 否 | — | 权限标识(如 qms:iqc:add) | UQ |
| path | VARCHAR(255) | 是 | NULL | 前端路由/接口路径 | — |
| component | VARCHAR(255) | 是 | NULL | 前端组件 | — |
| icon | VARCHAR(64) | 是 | NULL | 图标 | — |
| sort | INT | 否 | 0 | 排序 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.4  qms\_user\_role  用户角色关联

表 7-4  用户角色关联（qms\_user\_role）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| user\_id | BIGINT UNSIGNED | 否 | — | 用户ID | UQ |
| role\_id | BIGINT UNSIGNED | 否 | — | 角色ID | UQ |

### 7.3.5  qms\_role\_permission  角色权限关联

表 7-5  角色权限关联（qms\_role\_permission）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| role\_id | BIGINT UNSIGNED | 否 | — | 角色ID | UQ |
| permission\_id | BIGINT UNSIGNED | 否 | — | 权限ID | UQ |

### 7.3.6  qms\_dept  部门表

表 7-6  部门表（qms\_dept）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| parent\_id | BIGINT UNSIGNED | 否 | 0 | 父部门ID | IDX |
| dept\_code | VARCHAR(64) | 否 | — | 部门编码 | UQ |
| dept\_name | VARCHAR(128) | 否 | — | 部门名称 | — |
| leader | VARCHAR(64) | 是 | NULL | 负责人 | — |
| sort | INT | 否 | 0 | 排序 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.7  qms\_dict\_type  字典类型

表 7-7  字典类型（qms\_dict\_type）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| dict\_code | VARCHAR(64) | 否 | — | 字典编码 | UQ |
| dict\_name | VARCHAR(128) | 否 | — | 字典名称 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.8  qms\_dict\_item  字典项

表 7-8  字典项（qms\_dict\_item）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| dict\_code | VARCHAR(64) | 否 | — | 字典编码 | UQ |
| item\_value | VARCHAR(64) | 否 | — | 字典值 | UQ |
| item\_label | VARCHAR(128) | 否 | — | 显示文本 | — |
| sort | INT | 否 | 0 | 排序 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.9  qms\_operation\_log  操作/审计日志

表 7-9  操作/审计日志（qms\_operation\_log）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| user\_id | BIGINT UNSIGNED | 是 | NULL | 操作人 | IDX |
| module | VARCHAR(64) | 是 | NULL | 模块 | — |
| action | VARCHAR(64) | 是 | NULL | 操作 | — |
| method | VARCHAR(8) | 是 | NULL | 请求方法 | — |
| url | VARCHAR(255) | 是 | NULL | 请求地址 | — |
| ip | VARCHAR(64) | 是 | NULL | IP | — |
| params | TEXT | 是 | NULL | 请求参数 | — |
| result\_code | INT | 是 | NULL | 业务码 | — |
| cost\_ms | INT | 是 | NULL | 耗时(ms) | — |
| created\_at | DATETIME | 否 | CURRENT\_TIMESTAMP | 创建时间 | IDX |

### 7.3.10  qms\_file  附件登记表

表 7-10  附件登记表（qms\_file）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| biz\_type | VARCHAR(64) | 否 | — | 业务类型 | IDX |
| biz\_id | BIGINT UNSIGNED | 是 | NULL | 业务ID | IDX |
| file\_name | VARCHAR(255) | 否 | — | 原始文件名 | — |
| file\_path | VARCHAR(255) | 否 | — | 存储路径(/storage/...) | — |
| file\_size | BIGINT | 否 | 0 | 字节数 | — |
| file\_ext | VARCHAR(16) | 是 | NULL | 扩展名 | — |
| mime\_type | VARCHAR(64) | 是 | NULL | MIME | — |
| uploader\_id | BIGINT UNSIGNED | 是 | NULL | 上传人 | — |
| created\_at | DATETIME | 否 | CURRENT\_TIMESTAMP | 上传时间 | — |

### 7.3.11  qms\_code\_rule  编码规则

表 7-11  编码规则（qms\_code\_rule）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| rule\_code | VARCHAR(64) | 否 | — | 规则编码(单号类型) | UQ |
| prefix | VARCHAR(32) | 否 | — | 前缀 | — |
| date\_pattern | VARCHAR(16) | 是 | Ymd | 日期格式 | — |
| seq\_len | INT | 否 | 4 | 流水号位数 | — |
| current\_seq | INT | 否 | 0 | 当前流水 | — |
| reset\_type | TINYINT | 否 | 1 | 重置 1按日 2按月 3按年 4不重置 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.12  qms\_supplier  供应商表

表 7-12  供应商表（qms\_supplier）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| supplier\_code | VARCHAR(64) | 否 | — | 供应商编码 | UQ |
| supplier\_name | VARCHAR(128) | 否 | — | 供应商名称 | IDX |
| short\_name | VARCHAR(64) | 是 | NULL | 简称 | — |
| category | VARCHAR(32) | 是 | NULL | 类别(原料/辅料/服务) | — |
| grade | VARCHAR(8) | 是 | NULL | 等级 A/B/C/D | — |
| contact | VARCHAR(64) | 是 | NULL | 联系人 | — |
| phone | VARCHAR(20) | 是 | NULL | 电话 | — |
| email | VARCHAR(128) | 是 | NULL | 邮箱 | — |
| address | VARCHAR(255) | 是 | NULL | 地址 | — |
| tax\_no | VARCHAR(64) | 是 | NULL | 税号 | — |
| status | TINYINT | 否 | 1 | 状态 1合格 2潜在 3暂停 4淘汰 | — |
| audit\_date | DATE | 是 | NULL | 准入审核日期 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.13  qms\_material  物料表

表 7-13  物料表（qms\_material）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| material\_code | VARCHAR(64) | 否 | — | 物料编码 | UQ |
| material\_name | VARCHAR(128) | 否 | — | 物料名称 | — |
| spec | VARCHAR(128) | 是 | NULL | 规格 | — |
| unit | VARCHAR(16) | 是 | NULL | 单位 | — |
| category | VARCHAR(32) | 是 | NULL | 类别(原料/辅料/包材) | — |
| key\_flag | TINYINT | 否 | 0 | 是否关键件 | — |
| supplier\_id | BIGINT UNSIGNED | 是 | NULL | 默认供应商 | IDX |
| risk\_level | TINYINT | 否 | 1 | 风险等级 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.14  qms\_product  产品表

表 7-14  产品表（qms\_product）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| product\_code | VARCHAR(64) | 否 | — | 产品编码 | UQ |
| product\_name | VARCHAR(128) | 否 | — | 产品名称 | — |
| model | VARCHAR(128) | 是 | NULL | 型号 | — |
| unit | VARCHAR(16) | 是 | NULL | 单位 | — |
| customer\_id | BIGINT UNSIGNED | 是 | NULL | 客户ID | IDX |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.15  qms\_customer  客户表

表 7-15  客户表（qms\_customer）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| customer\_code | VARCHAR(64) | 否 | — | 客户编码 | UQ |
| customer\_name | VARCHAR(128) | 否 | — | 客户名称 | — |
| contact | VARCHAR(64) | 是 | NULL | 联系人 | — |
| phone | VARCHAR(20) | 是 | NULL | 电话 | — |
| email | VARCHAR(128) | 是 | NULL | 邮箱 | — |
| address | VARCHAR(255) | 是 | NULL | 地址 | — |
| level | VARCHAR(8) | 是 | NULL | 客户等级 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.16  qms\_process  工序表

表 7-16  工序表（qms\_process）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| process\_code | VARCHAR(64) | 否 | — | 工序编码 | UQ |
| process\_name | VARCHAR(128) | 否 | — | 工序名称 | — |
| workshop | VARCHAR(64) | 是 | NULL | 所属车间 | — |
| seq | INT | 否 | 0 | 工序顺序 | — |
| special\_flag | TINYINT | 否 | 0 | 是否特殊过程 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.17  qms\_defect\_code  不良/缺陷代码表

表 7-17  不良/缺陷代码表（qms\_defect\_code）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| defect\_code | VARCHAR(64) | 否 | — | 不良代码 | UQ |
| defect\_name | VARCHAR(128) | 否 | — | 不良名称 | — |
| category | VARCHAR(32) | 是 | NULL | 类别(来料/制程/客诉/其他) | IDX |
| parent\_id | BIGINT UNSIGNED | 否 | 0 | 父级(多级) | — |
| level | TINYINT | 否 | 1 | 层级 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.18  qms\_inspection\_item  检验项目表

表 7-18  检验项目表（qms\_inspection\_item）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| item\_code | VARCHAR(64) | 否 | — | 项目编码 | UQ |
| item\_name | VARCHAR(128) | 否 | — | 项目名称 | — |
| category | VARCHAR(32) | 是 | NULL | 类别(尺寸/功能/外观/可靠性) | — |
| unit | VARCHAR(16) | 是 | NULL | 单位 | — |
| method | VARCHAR(255) | 是 | NULL | 检测方法 | — |
| standard\_desc | VARCHAR(255) | 是 | NULL | 标准描述 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.19  qms\_sampling\_plan  抽样方案表

表 7-19  抽样方案表（qms\_sampling\_plan）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| plan\_code | VARCHAR(64) | 否 | — | 方案编码 | UQ |
| plan\_name | VARCHAR(128) | 否 | — | 方案名称 | — |
| std\_ref | VARCHAR(64) | 是 | NULL | 依据标准(GB/T2828.1) | — |
| aql | DECIMAL(6,3) | 是 | NULL | AQL值 | — |
| lot\_min | INT | 是 | 0 | 批量下限 | — |
| lot\_max | INT | 是 | 0 | 批量上限 | — |
| sample\_size | INT | 是 | 0 | 样本量 | — |
| ac | INT | 是 | 0 | 允收数Ac | — |
| re | INT | 是 | 0 | 拒收数Re | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.20  qms\_inspection\_standard  SIP 检验标准主表

表 7-20  SIP 检验标准主表（qms\_inspection\_standard）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| std\_no | VARCHAR(64) | 否 | — | 标准编号 | UQ |
| std\_name | VARCHAR(128) | 否 | — | 标准名称 | — |
| std\_type | TINYINT | 否 | 1 | 类型 1物料 2产品 3工序 | IDX |
| target\_id | BIGINT UNSIGNED | 否 | 0 | 对象ID(物料/产品/工序) | IDX |
| version | VARCHAR(32) | 否 | V1.0 | 版本号 | — |
| effective\_date | DATE | 是 | NULL | 生效日期 | — |
| status | TINYINT | 否 | 1 | 状态 1草稿 2生效 3作废 | — |
| document\_id | BIGINT UNSIGNED | 是 | NULL | 关联文件ID | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 编制人 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.21  qms\_standard\_item  检验标准明细

表 7-21  检验标准明细（qms\_standard\_item）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| standard\_id | BIGINT UNSIGNED | 否 | — | 标准ID | IDX |
| item\_id | BIGINT UNSIGNED | 否 | — | 检验项目ID | IDX |
| seq | INT | 否 | 0 | 序号 | — |
| lsl | DECIMAL(18,4) | 是 | NULL | 规格下限LSL | — |
| usl | DECIMAL(18,4) | 是 | NULL | 规格上限USL | — |
| target | DECIMAL(18,4) | 是 | NULL | 目标值 | — |
| unit | VARCHAR(16) | 是 | NULL | 单位 | — |
| sample\_plan\_id | BIGINT UNSIGNED | 是 | NULL | 抽样方案ID | — |
| judge\_type | TINYINT | 否 | 1 | 判定方式 1计量 2计数 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.22  qms\_incoming\_lot  来料批次表

表 7-22  来料批次表（qms\_incoming\_lot）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| lot\_no | VARCHAR(64) | 否 | — | 批次号 | UQ |
| supplier\_id | BIGINT UNSIGNED | 否 | — | 供应商ID | IDX |
| material\_id | BIGINT UNSIGNED | 否 | — | 物料ID | IDX |
| po\_no | VARCHAR(64) | 是 | NULL | 采购单号 | — |
| qty | DECIMAL(18,4) | 否 | 0 | 来料数量 | — |
| arrival\_date | DATE | 是 | NULL | 到货日期 | — |
| lot\_status | TINYINT | 否 | 1 | 批次状态 1待检 2检验中 3合格 4不合格 5特采 | IDX |
| warehouse | VARCHAR(64) | 是 | NULL | 仓库 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.23  qms\_inspection\_order  检验单表

表 7-23  检验单表（qms\_inspection\_order）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| order\_no | VARCHAR(64) | 否 | — | 检验单号 | UQ |
| inspection\_type | VARCHAR(16) | 否 | — | 类型 IQC/IPQC/FQC/OQC/FAI首件/PATROL巡检 | IDX |
| ref\_type | VARCHAR(32) | 是 | NULL | 来源类型(批次/工单/出货单) | — |
| ref\_id | BIGINT UNSIGNED | 是 | NULL | 来源ID | IDX |
| product\_id | BIGINT UNSIGNED | 是 | NULL | 产品ID | IDX |
| material\_id | BIGINT UNSIGNED | 是 | NULL | 物料ID | — |
| lot\_id | BIGINT UNSIGNED | 是 | NULL | 来料批次ID | — |
| process\_id | BIGINT UNSIGNED | 是 | NULL | 工序ID | — |
| workshop | VARCHAR(64) | 是 | NULL | 车间/产线 | — |
| order\_qty | DECIMAL(18,4) | 是 | 0 | 送检数量 | — |
| sample\_qty | DECIMAL(18,4) | 是 | 0 | 抽样数量 | — |
| inspector\_id | BIGINT UNSIGNED | 是 | NULL | 检验员 | IDX |
| inspect\_date | DATE | 是 | NULL | 检验日期 | — |
| status | TINYINT | 否 | 1 | 状态 1待检 2检验中 3已完成 4已关闭 | IDX |
| result | TINYINT | 是 | NULL | 结论 1合格 2不合格 3让步 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.24  qms\_inspection\_result  检验结果明细

表 7-24  检验结果明细（qms\_inspection\_result）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| order\_id | BIGINT UNSIGNED | 否 | — | 检验单ID | IDX |
| standard\_item\_id | BIGINT UNSIGNED | 是 | NULL | 标准明细ID | — |
| item\_id | BIGINT UNSIGNED | 是 | NULL | 检验项目ID | — |
| sample\_no | VARCHAR(32) | 是 | NULL | 样本序号 | — |
| measured\_value | VARCHAR(64) | 是 | NULL | 实测值 | — |
| qty\_inspected | DECIMAL(18,4) | 是 | 0 | 检验数量 | — |
| qty\_defect | DECIMAL(18,4) | 是 | 0 | 不良数量 | — |
| judge | TINYINT | 是 | NULL | 单项判定 1合格 2不合格 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.25  qms\_defect\_record  不良记录表

表 7-25  不良记录表（qms\_defect\_record）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| order\_id | BIGINT UNSIGNED | 否 | — | 检验单ID | IDX |
| defect\_code\_id | BIGINT UNSIGNED | 是 | NULL | 不良代码ID | IDX |
| defect\_qty | DECIMAL(18,4) | 否 | 0 | 不良数量 | — |
| defect\_desc | VARCHAR(255) | 是 | NULL | 不良描述 | — |
| severity | TINYINT | 否 | 1 | 严重度 1轻微 2严重 3致命 | — |
| dept\_id | BIGINT UNSIGNED | 是 | NULL | 责任部门 | — |
| handler\_id | BIGINT UNSIGNED | 是 | NULL | 处理人 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

### 7.3.26  qms\_line\_stop  停线记录表

表 7-26  停线记录表（qms\_line\_stop）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| stop\_no | VARCHAR(64) | 否 | — | 停线单号 | UQ |
| workshop | VARCHAR(64) | 否 | — | 车间/产线 | — |
| process\_id | BIGINT UNSIGNED | 是 | NULL | 工序ID | — |
| product\_id | BIGINT UNSIGNED | 是 | NULL | 产品ID | — |
| reason | VARCHAR(255) | 否 | — | 停线原因 | — |
| start\_time | DATETIME | 是 | NULL | 停线时间 | — |
| resume\_time | DATETIME | 是 | NULL | 恢复时间 | — |
| duration\_min | INT | 是 | 0 | 持续分钟 | — |
| initiator\_id | BIGINT UNSIGNED | 是 | NULL | 发起人 | — |
| approve\_status | TINYINT | 否 | 1 | 审批 1待审 2通过 3驳回 | — |
| handle\_measure | VARCHAR(500) | 是 | NULL | 处理措施 | — |
| status | TINYINT | 否 | 1 | 状态 1停线中 2已恢复 | — |

### 7.3.27  qms\_nonconformance  不合格单NCR

表 7-27  不合格单NCR（qms\_nonconformance）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| ncr\_no | VARCHAR(64) | 否 | — | 不合格单号 | UQ |
| source\_type | VARCHAR(16) | 否 | — | 来源 IQC/IPQC/FQC/客诉/其他 | IDX |
| order\_id | BIGINT UNSIGNED | 是 | NULL | 关联检验单 | — |
| lot\_id | BIGINT UNSIGNED | 是 | NULL | 关联批次 | — |
| defect\_desc | VARCHAR(500) | 是 | NULL | 不良描述 | — |
| qty | DECIMAL(18,4) | 否 | 0 | 不合格数量 | — |
| disposition | TINYINT | 是 | NULL | 处置 1退货 2让步 3返工 4挑选 5报废 | — |
| mrb\_result | VARCHAR(255) | 是 | NULL | MRB评审结论 | — |
| status | TINYINT | 否 | 1 | 状态 1待处理 2评审中 3已处置 4已关闭 | IDX |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 责任人 | — |
| close\_date | DATE | 是 | NULL | 关闭日期 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.28  qms\_capa  纠正预防措施CAPA

表 7-28  纠正预防措施CAPA（qms\_capa）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| capa\_no | VARCHAR(64) | 否 | — | CAPA单号 | UQ |
| source\_type | VARCHAR(16) | 否 | — | 来源 NCR/客诉/8D/稽核/其他 | IDX |
| source\_id | BIGINT UNSIGNED | 是 | NULL | 来源ID | — |
| problem\_desc | VARCHAR(500) | 是 | NULL | 问题描述 | — |
| root\_cause | VARCHAR(500) | 是 | NULL | 根本原因 | — |
| action | VARCHAR(1000) | 是 | NULL | 措施内容 | — |
| action\_type | TINYINT | 否 | 1 | 类型 1纠正 2预防 | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 责任人 | — |
| dept\_id | BIGINT UNSIGNED | 是 | NULL | 责任部门 | — |
| due\_date | DATE | 是 | NULL | 要求完成日期 | — |
| complete\_date | DATE | 是 | NULL | 实际完成日期 | — |
| verify\_result | TINYINT | 是 | NULL | 验证 1有效 2无效 3待验证 | — |
| verify\_by | BIGINT UNSIGNED | 是 | NULL | 验证人 | — |
| status | TINYINT | 否 | 1 | 状态 1进行中 2待验证 3已关闭 | IDX |

### 7.3.29  qms\_complaint  客诉单

表 7-29  客诉单（qms\_complaint）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| complaint\_no | VARCHAR(64) | 否 | — | 客诉单号 | UQ |
| customer\_id | BIGINT UNSIGNED | 否 | — | 客户ID | IDX |
| product\_id | BIGINT UNSIGNED | 是 | NULL | 产品ID | — |
| complaint\_date | DATE | 否 | — | 投诉日期 | — |
| level | TINYINT | 否 | 1 | 级别 1一般 2重要 3重大 | — |
| source | VARCHAR(32) | 是 | NULL | 来源 邮件/电话/门户 | — |
| description | VARCHAR(1000) | 是 | NULL | 投诉内容 | — |
| qty\_affected | DECIMAL(18,4) | 是 | 0 | 影响数量 | — |
| need\_8d | TINYINT | 否 | 0 | 是否需要8D | — |
| handler\_id | BIGINT UNSIGNED | 是 | NULL | 处理人 | — |
| status | TINYINT | 否 | 1 | 状态 1待处理 2处理中 3已回复 4已关闭 | IDX |
| close\_date | DATE | 是 | NULL | 关闭日期 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.30  qms\_8d\_report  8D 报告

表 7-30  8D 报告（qms\_8d\_report）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| report\_no | VARCHAR(64) | 否 | — | 8D报告编号 | UQ |
| complaint\_id | BIGINT UNSIGNED | 是 | NULL | 关联客诉ID | IDX |
| d1\_team | VARCHAR(500) | 是 | NULL | D1 小组成员 | — |
| d2\_problem | TEXT | 是 | NULL | D2 问题描述 | — |
| d3\_containment | TEXT | 是 | NULL | D3 临时遏制 | — |
| d4\_root\_cause | TEXT | 是 | NULL | D4 根本原因 | — |
| d5\_corrective | TEXT | 是 | NULL | D5 纠正措施 | — |
| d6\_implement | TEXT | 是 | NULL | D6 实施验证 | — |
| d7\_prevent | TEXT | 是 | NULL | D7 预防再发 | — |
| d8\_close | TEXT | 是 | NULL | D8 关闭确认 | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 负责人 | — |
| due\_date | DATE | 是 | NULL | 提交期限 | — |
| status | TINYINT | 否 | 1 | 状态 1进行中 2待审核 3已关闭 | IDX |

### 7.3.31  qms\_lab\_sample  样品登记/承认

表 7-31  样品登记/承认（qms\_lab\_sample）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| sample\_no | VARCHAR(64) | 否 | — | 样品编号 | UQ |
| sample\_name | VARCHAR(128) | 否 | — | 样品名称 | — |
| source\_type | VARCHAR(32) | 是 | NULL | 来源 来料/制程/客诉/NPI/送检 | — |
| source\_id | BIGINT UNSIGNED | 是 | NULL | 来源ID | — |
| product\_id | BIGINT UNSIGNED | 是 | NULL | 产品ID | — |
| sample\_type | TINYINT | 否 | 1 | 类型 1承认 2测试 | — |
| received\_date | DATE | 是 | NULL | 接收日期 | — |
| qty | DECIMAL(18,4) | 是 | 0 | 数量 | — |
| status | TINYINT | 否 | 1 | 状态 1待检 2测试中 3已完成 4已承认 | IDX |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.32  qms\_test\_task  测试任务

表 7-32  测试任务（qms\_test\_task）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| task\_no | VARCHAR(64) | 否 | — | 测试任务号 | UQ |
| sample\_id | BIGINT UNSIGNED | 否 | — | 样品ID | IDX |
| test\_type | VARCHAR(32) | 是 | NULL | 类型 可靠性/功能/尺寸/材料 | — |
| standard\_ref | VARCHAR(128) | 是 | NULL | 依据标准 | — |
| test\_condition | VARCHAR(255) | 是 | NULL | 测试条件 | — |
| plan\_start | DATE | 是 | NULL | 计划开始 | — |
| plan\_end | DATE | 是 | NULL | 计划结束 | — |
| tester\_id | BIGINT UNSIGNED | 是 | NULL | 测试员 | — |
| status | TINYINT | 否 | 1 | 状态 1待测 2测试中 3已完成 | IDX |
| report\_file\_id | BIGINT UNSIGNED | 是 | NULL | 报告文件ID | — |
| conclusion | VARCHAR(255) | 是 | NULL | 结论 | — |

### 7.3.33  qms\_test\_result  测试结果明细

表 7-33  测试结果明细（qms\_test\_result）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| task\_id | BIGINT UNSIGNED | 否 | — | 测试任务ID | IDX |
| item\_name | VARCHAR(128) | 是 | NULL | 测试项 | — |
| method | VARCHAR(255) | 是 | NULL | 方法 | — |
| measured | VARCHAR(64) | 是 | NULL | 实测 | — |
| requirement | VARCHAR(128) | 是 | NULL | 要求 | — |
| judge | TINYINT | 是 | NULL | 判定 1合格 2不合格 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.34  qms\_equipment  设备/量具台账

表 7-34  设备/量具台账（qms\_equipment）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| equip\_code | VARCHAR(64) | 否 | — | 设备/量具编号 | UQ |
| equip\_name | VARCHAR(128) | 否 | — | 名称 | — |
| model | VARCHAR(128) | 是 | NULL | 型号 | — |
| location | VARCHAR(64) | 是 | NULL | 存放位置 | — |
| calibrate\_cycle | INT | 是 | 0 | 校准周期(天) | — |
| last\_calibrate\_date | DATE | 是 | NULL | 上次校准 | — |
| next\_calibrate\_date | DATE | 是 | NULL | 下次校准 | IDX |
| status | TINYINT | 否 | 1 | 状态 1正常 2待校准 3停用 | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 责任人 | — |

### 7.3.35  qms\_document  体系文件台账

表 7-35  体系文件台账（qms\_document）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| doc\_no | VARCHAR(64) | 否 | — | 文件编号 | UQ |
| doc\_name | VARCHAR(128) | 否 | — | 文件名称 | — |
| doc\_type | VARCHAR(32) | 是 | NULL | 类型 SIP/PFMEA/控制计划/程序文件/记录 | IDX |
| version | VARCHAR(32) | 否 | V1.0 | 版本 | — |
| effective\_date | DATE | 是 | NULL | 生效日期 | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 编制人 | — |
| file\_id | BIGINT UNSIGNED | 是 | NULL | 文件附件ID | — |
| status | TINYINT | 否 | 1 | 状态 1草稿 2评审 3生效 4作废 | IDX |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.36  qms\_audit\_record  稽核记录

表 7-36  稽核记录（qms\_audit\_record）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| audit\_no | VARCHAR(64) | 否 | — | 稽核单号 | UQ |
| audit\_type | VARCHAR(32) | 是 | NULL | 类型 内部/客户/第三方 | — |
| plan\_date | DATE | 是 | NULL | 计划日期 | — |
| audit\_date | DATE | 是 | NULL | 实际日期 | — |
| scope | VARCHAR(255) | 是 | NULL | 稽核范围 | — |
| auditor | VARCHAR(64) | 是 | NULL | 稽核员 | — |
| finding | TEXT | 是 | NULL | 发现/不符合项 | — |
| nc\_count | INT | 是 | 0 | 不符合项数量 | — |
| status | TINYINT | 否 | 1 | 状态 1计划 2进行中 3已完成 | IDX |
| report\_file\_id | BIGINT UNSIGNED | 是 | NULL | 报告文件ID | — |

### 7.3.37  qms\_npi\_project  NPI 新产品导入

表 7-37  NPI 新产品导入（qms\_npi\_project）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| npi\_no | VARCHAR(64) | 否 | — | NPI 编号 | UQ |
| project\_name | VARCHAR(128) | 否 | — | 项目名称 | — |
| product\_id | BIGINT UNSIGNED | 是 | NULL | 产品ID | — |
| customer\_id | BIGINT UNSIGNED | 是 | NULL | 客户ID | — |
| stage | VARCHAR(16) | 是 | NULL | 阶段 EV/DV/PV/MP | — |
| sample\_eval | TEXT | 是 | NULL | 样品评估 | — |
| risk\_desc | TEXT | 是 | NULL | 风险识别 | — |
| trial\_status | VARCHAR(64) | 是 | NULL | 试产跟进状态 | — |
| sip\_id | BIGINT UNSIGNED | 是 | NULL | 制定SIP标准ID | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 负责人 | — |
| status | TINYINT | 否 | 1 | 状态 1进行中 2已完成 | IDX |

### 7.3.38  qms\_supplier\_assess  供应商绩效考核

表 7-38  供应商绩效考核（qms\_supplier\_assess）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| assess\_no | VARCHAR(64) | 否 | — | 考核单号 | UQ |
| supplier\_id | BIGINT UNSIGNED | 否 | — | 供应商ID | IDX |
| period | VARCHAR(7) | 否 | — | 考核周期(YYYY-MM) | IDX |
| quality\_score | DECIMAL(6,2) | 是 | 0 | 质量得分 | — |
| deliver\_score | DECIMAL(6,2) | 是 | 0 | 交付得分 | — |
| service\_score | DECIMAL(6,2) | 是 | 0 | 服务得分 | — |
| total\_score | DECIMAL(6,2) | 是 | 0 | 总得分 | — |
| grade | VARCHAR(8) | 是 | NULL | 等级 A/B/C/D | — |
| assess\_date | DATE | 是 | NULL | 考核日期 | — |
| assessor\_id | BIGINT UNSIGNED | 是 | NULL | 考核人 | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.39  qms\_supplier\_improve  供应商整改

表 7-39  供应商整改（qms\_supplier\_improve）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| improve\_no | VARCHAR(64) | 否 | — | 整改单号 | UQ |
| supplier\_id | BIGINT UNSIGNED | 否 | — | 供应商ID | IDX |
| source\_type | VARCHAR(32) | 是 | NULL | 来源 来料不良/客诉/考核 | — |
| source\_id | BIGINT UNSIGNED | 是 | NULL | 来源ID | — |
| problem | VARCHAR(500) | 是 | NULL | 问题描述 | — |
| require\_desc | VARCHAR(500) | 是 | NULL | 整改要求 | — |
| deadline | DATE | 是 | NULL | 截止日期 | — |
| reply\_content | TEXT | 是 | NULL | 供应商回复 | — |
| verify\_result | TINYINT | 是 | NULL | 验证 1有效 2无效 3待验证 | — |
| status | TINYINT | 否 | 1 | 状态 1待回复 2待验证 3已关闭 | IDX |
| close\_date | DATE | 是 | NULL | 关闭日期 | — |

### 7.3.40  qms\_quality\_stat  品质统计表

表 7-40  品质统计表（qms\_quality\_stat）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| stat\_date | DATE | 否 | — | 统计日期 | IDX |
| stat\_type | TINYINT | 否 | 1 | 周期 1日 2周 3月 | IDX |
| dim\_type | TINYINT | 否 | 1 | 维度 1整体 2产品 3工序 4供应商 | — |
| dim\_id | BIGINT UNSIGNED | 是 | NULL | 维度对象ID | — |
| inspect\_qty | DECIMAL(18,4) | 是 | 0 | 检验数量 | — |
| pass\_qty | DECIMAL(18,4) | 是 | 0 | 合格数量 | — |
| defect\_qty | DECIMAL(18,4) | 是 | 0 | 不良数量 | — |
| yield\_rate | DECIMAL(6,3) | 是 | 0 | 良率(%) | — |
| defect\_rate | DECIMAL(6,3) | 是 | 0 | 不良率(%) | — |
| remark | VARCHAR(255) | 是 | NULL | 备注 | — |

### 7.3.41  qms\_kpi\_target  KPI 目标与预警

表 7-41  KPI 目标与预警（qms\_kpi\_target）

| 字段 | 类型 | 空 | 默认 | 说明 | 键 |
| --- | --- | --- | --- | --- | --- |
| id | BIGINT UNSIGNED | 否 | 自增 | 主键 | PK |
| kpi\_code | VARCHAR(64) | 否 | — | KPI编码 | UQ |
| kpi\_name | VARCHAR(128) | 否 | — | KPI名称 | — |
| dim\_type | TINYINT | 否 | 1 | 统计维度 | — |
| target\_value | DECIMAL(6,3) | 是 | 0 | 目标值 | — |
| warn\_value | DECIMAL(6,3) | 是 | 0 | 预警阈值 | — |
| period | VARCHAR(16) | 是 | NULL | 周期 | — |
| owner\_id | BIGINT UNSIGNED | 是 | NULL | 责任人 | — |
| status | TINYINT | 否 | 1 | 状态 | — |

## 7.4  ER 图（核心实体关系）

![](assets/image6.png)

图 7-1  核心实体关系图（逻辑模型）

## 7.5  索引与性能设计

• 唯一索引：业务编码（\*\_code / \*\_no）防重并支撑幂等；关联表（用户-角色、角色-权限）建立联合唯一索引。

• 普通索引：外键逻辑字段（supplier\_id、material\_id、order\_id、standard\_id 等）与状态字段（status）建立索引，支撑列表过滤。

• 统计表 qms\_quality\_stat 按 (stat\_date, stat\_type, dim\_type) 建索引，支撑多维汇总与趋势查询。

• 大表（检验结果、不良记录、日志）按月归档或分区预留；列表查询避免全表扫描，导出走异步。

• 报表类聚合优先读 qms\_quality\_stat 预计算结果，避免实时大范围聚合。

## 7.6  初始化数据与字典

• 初始化角色：系统管理员、品质主管、IQC、IPQC、FQC/OQC、QE、实验室、供应商品质、供应商（门户）、客户（只读）。

• 初始化字典：检验类型（IQC/IPQC/FQC/OQC/FAI/PATROL）、不良类别、严重度、处置方式、客诉级别、8D 状态、供应商等级、判定方式等。

• 初始化编码规则：IQC/IPQC/FQC/OQC 检验单号、NCR 单号、客诉单号、8D 编号、CAPA 单号、整改单号、考核单号。

• 初始化 KPI：良率、不良率、客诉及时率、8D 按期关闭率、供应商合格率等目标与预警阈值。

# 8  前端设计

## 8.1  技术栈与工程结构

前端采用 uni-app + Vue 3 + Vite，一套代码支持 H5、微信小程序与 App。目录结构参照财务系统前端规范：

```text
{front}
├─ src/
│  ├─ pages/            # 页面（按模块分子目录：iqc / ipqc / fqc / complaint ...）
│  ├─ components/       # 通用组件（表单、表格、搜索栏、文件上传、选择器、图表）
│  ├─ api/              # 接口封装（按模块拆分，统一走 request.js）
│  ├─ store/            # 状态管理（Pinia/Vuex：用户、字典、权限）
│  ├─ utils/            # request.js、日期、金额、校验、权限指令
│  ├─ static/           # 静态资源
│  ├─ config.js         # 环境配置（VITE_API_BASE_URL）
│  └─ App.vue / main.js
└─ vite.config.js
```

## 8.2  页面清单（主要）

表 8-1  前端页面清单

| 模块 | 页面 | 类型 |
| --- | --- | --- |
| M01 | 登录、用户管理、角色权限、部门、字典、操作日志 | PC 为主 |
| M02 | 供应商/物料/产品/客户/工序/不良代码（列表+表单） | PC 为主 |
| M03 | 检验项目、抽样方案、SIP 标准（含明细分项） | PC |
| M04 | 来料批次、IQC 开单、检验录入、判定、报表 | PC + 移动录检 |
| M05 | 首件、巡检、停线（移动巡检） | 移动 H5/小程序 |
| M06 | FQC 成品检验、OQC 出货检验 | PC + 移动 |
| M07 | NCR、MRB、CAPA | PC |
| M08 | 客诉、8D 报告、回复 | PC |
| M09 | 样品、测试任务、结果、设备校准 | PC |
| M10 | 体系文件、稽核、NPI | PC |
| M12 | 供应商考核、整改 | PC |
| M13 | 品质看板、趋势、KPI、报表导出 | PC + 大屏 |

## 8.3  组件与交互规范

• 统一页面范式：顶部搜索栏（条件+重置）→ 工具栏（新增/批量/导出）→ 数据表格（分页/排序/多选）→ 详情/表单弹层。

• 表单：必填校验、数字/日期控件、字典下拉统一从字典接口加载并缓存；提交前二次校验。

• 移动端（巡检/录检）：扫码定位产线/工序、大按钮、离线暂存、拍照上传。

• 权限：按钮级权限指令 v-perm，无权限隐藏；路由守卫校验登录态与菜单权限。

## 8.4  状态管理与请求封装

• 用户态（token、用户信息、权限集合）持久化到本地存储，启动时校验有效性。

• 字典数据全局缓存，减少重复请求；变更后按需刷新。

• request.js 统一处理重试、错误提示、loading、401 跳转。

# 9  安全设计

表 9-1  安全设计要点

| 安全域 | 措施 |
| --- | --- |
| 身份认证 | 账号密码登录，密码 bcrypt 哈希；登录签发 Token（有效期可配置），支持登出失效。 |
| 访问控制 | RBAC：用户-角色-权限；接口级权限点校验 + 数据范围（全部/本部门/本部门及下级/仅本人）。 |
| 接口安全 | 统一鉴权中间件；参数验证器校验；ORM 参数绑定防 SQL 注入；限流防刷。 |
| 数据安全 | 敏感字段脱敏展示；操作审计日志；软删除保留痕迹；数据库定期备份。 |
| 上传安全 | 白名单扩展名 + MIME 校验 + 大小限制；上传目录不可执行脚本。 |
| 传输安全 | 生产强制 HTTPS；Token 传输加密。 |
| 前端安全 | 输出转义防 XSS；按钮/路由权限控制；不存放敏感逻辑。 |
| 运维安全 | 最小权限数据库账号；日志留存；异常告警。 |

# 10  开发协作与分工

## 10.1  团队与角色

表 10-1  团队角色

| 角色 | 人员 | 职责 |
| --- | --- | --- |
| 项目经理 | PM | 需求梳理、文档、进度与质量把控、对接需求方 |
| 后端/前端开发 A | 开发A | 负责检验执行主线模块（全栈） |
| 后端/前端开发 B | 开发B | 负责改进与体系主线模块（全栈） |
| 测试 | QA（可兼任） | 测试用例、接口/集成/UAT 测试 |

## 10.2  两人分工方案（模块纵向切分）

协作策略：公共底座先共建，随后两人按业务主线“纵向切分、各自全栈”，减少同表并发修改冲突；数据库由 A 统一出 DDL 基线，双方评审后冻结。

表 10-2  分工方案

| 分工 | 负责模块 | 涉及数据表 |
| --- | --- | --- |
| 公共底座（A 主导，B 参与） | M01 系统权限、M02 基础数据、公共库（响应/编码/文件/导出）、登录鉴权、前端 request 封装与框架脚手架 | 系统管理 11 张 + 基础主数据 6 张 |
| 开发 A：检验执行主线 | M03 SIP、M04 IQC、M05 IPQC与停线、M06 FQC/OQC、M07 不合格与MRB | qms\_inspection\_\*、qms\_incoming\_lot、qms\_defect\_record、qms\_line\_stop、qms\_nonconformance、qms\_standard\_\*、qms\_sampling\_plan、qms\_inspection\_item |
| 开发 B：改进与体系主线 | M08 客诉与8D/CAPA、M09 实验室、M10 体系文件与稽核、M11 NPI、M12 供应商质量、M13 品质数据与看板、M14 报表 | qms\_complaint、qms\_8d\_report、qms\_capa、qms\_lab\_\*、qms\_test\_\*、qms\_equipment、qms\_document、qms\_audit\_record、qms\_npi\_project、qms\_supplier\_assess、qms\_supplier\_improve、qms\_quality\_stat、qms\_kpi\_target |

说明：M07 的 CAPA 与 M08 共享 qms\_capa 表，由 B 负责该表结构与读写接口，A 通过接口调用或写入约定的字段，避免双写冲突。

## 10.3  协作流程（接口先行 / 契约驱动）

• 需求与设计评审：本文档评审通过后冻结 V1.0 基线。

• 数据库先行：A 输出 qms\_schema.sql 基线 → 双方评审 → 冻结；变更走变更记录。

• 接口契约先行：以 Apifox/OpenAPI 维护接口契约（路径、入参、出参、错误码），前后端据此并行，契约变更需评审。

• 开发联调：按模块提测 → 联调 → 修复 → 回归。

• 代码评审（Code Review）：所有合并需至少一名对方 review，公共库与公共表变更必须双人确认。

• 每日站会同步进度与阻塞；每周里程碑核对。

## 10.4  代码与版本规范

• 后端遵循 PSR-12；前端遵循 ESLint + Prettier；提交前本地钩子校验。

• Git 分支：main（生产）/ develop（集成）/ feature/\<模块\>（功能）/ hotfix/\<问题\>（紧急修复）。

• 提交信息规范：feat/fix/docs/refactor/test/chore + 简述（Conventional Commits）。

• 合并请求（MR/PR）：描述变更、影响范围、自测结果，通过评审后合入 develop。

• 版本发布：develop → 测试 → main，打 tag（vX.Y.Z）。

## 10.5  里程碑与迭代计划

表 10-3  里程碑计划（8 周）

| 阶段 | 周期 | 主要交付 | 负责人 |
| --- | --- | --- | --- |
| S0 需求与设计 | 第 1 周 | 本文档评审、需求确认、原型/页面清单 | PM + 双方 |
| S1 公共底座 | 第 1-2 周 | 系统权限、基础数据、公共库、框架脚手架、登录鉴权、request 封装 | A 主导 / B 参与 |
| S2 检验主线 | 第 3-4 周 | SIP、IQC、IPQC/停线、FQC/OQC、NCR/MRB（A） | A |
| S3 改进体系主线 | 第 3-5 周 | 客诉8D/CAPA、实验室、文件稽核、NPI、供应商、品质统计（B） | B |
| S4 集成联调 | 第 6 周 | 接口联调、数据打通、看板、导出 | 双方 |
| S5 测试与 UAT | 第 7 周 | 测试用例执行、缺陷修复、UAT | QA + 双方 |
| S6 上线与运维 | 第 8 周 | 部署上线、数据初始化、培训、试运行 | PM + 运维 |

# 11  测试与验收

## 11.1  测试策略

表 11-1  测试策略

| 层次 | 内容 | 方法/工具 |
| --- | --- | --- |
| 单元测试 | Service 业务规则（判定、抽样、评分、统计） | PHPUnit |
| 接口测试 | 全部接口的正向/异常/权限用例 | Apifox / Postman |
| 集成测试 | 跨模块流程（IQC→NCR→CAPA、客诉→8D→验证） | 场景用例 |
| 前端测试 | 页面交互、权限、兼容性 | 手工 + 浏览器/真机 |
| UAT 验收 | 真实业务数据走查，需求方验收 | UAT 清单 |

## 11.2  测试用例示例

表 11-2  测试用例示例

| 编号 | 场景 | 步骤 | 预期结果 |
| --- | --- | --- | --- |
| TC-IQC-01 | 来料检验合格放行 | 登记批次→开单→录入实测值均在上下限内→判定 | 整单合格，批次状态合格 |
| TC-IQC-02 | 来料检验不合格转 NCR | 录入超上限制值→判定不合格 | 生成 NCR，批次隔离 |
| TC-NCR-01 | MRB 让步接收 | 对 NCR 评审选择让步 | 状态已处置，记录结论 |
| TC-CMP-01 | 客诉触发 8D | 登记需 8D 客诉 | 自动生成 8D 草稿 |
| TC-CAPA-01 | CAPA 验证无效回流 | 验证结果选无效 | CAPA 回到进行中，提示重新分析 |
| TC-AUTH-01 | 无权限访问 | 以无该权限角色调用接口 | 返回 403，前端提示无权限 |
| TC-STOP-01 | 停线审批恢复 | 发起停线→审批通过→恢复 | 状态流转正确，记录时长 |

## 11.3  验收标准

• 功能：需求清单（QC 7 项 + QE 8 项）全部实现并通过 UAT。

• 接口：接口清单全部联通，错误码符合约定，鉴权与权限生效。

• 数据：数据库符合设计规范，脚本可一键建库，无物理外键。

• 性能：常规查询 ≤ 1s，导出可用，并发达标。

• 质量：严重缺陷 0，一般缺陷已修复或评审接受。

• 文档：开发文档、接口契约、部署手册齐备。

# 12  部署与运维

## 12.1  环境清单

表 12-1  环境清单

| 项 | 要求 |
| --- | --- |
| 操作系统 | Linux（CentOS/Ubuntu）或 Windows Server |
| Web 服务 | Nginx + PHP-FPM |
| PHP | 8.0（扩展：pdo\_mysql、mbstring、gd、bcmath、zip） |
| 数据库 | MySQL 8.0 |
| 缓存（可选） | Redis 6+ |
| 前端 | uni-app 构建 H5 静态资源，Nginx 托管 |

## 12.2  部署步骤

• 1) 安装 PHP 8.0 + 扩展、MySQL 8.0、Nginx、Composer。

• 2) 拉取代码，composer install；前端 pnpm install && build。

• 3) 创建数据库，执行 qms\_schema.sql 建表，导入初始化数据。

• 4) 配置 .env（数据库、缓存、存储）；public/storage 软链到 storage/app。

• 5) 配置 Nginx 站点与 /api、/storage 转发，设置超时。

• 6) 赋权 storage 与 runtime 目录；启动 PHP-FPM 与 Nginx。

• 7) 冒烟测试（登录、列表、上传、导出）。

## 12.3  运维与备份

• 数据库每日全量备份 + 增量 binlog，保留 ≥ 30 天；定期演练恢复。

• 附件存储定期备份，重要文件可归档至对象存储。

• 监控：接口错误率、慢查询、磁盘、进程；异常告警至企业微信/飞书。

• 日志：应用日志按天切割，保留 ≥ 90 天；审计日志长期留存。

# 13  附录

## 13.1  命名规范汇总

表 13-1  命名规范

| 对象 | 规范 | 示例 |
| --- | --- | --- |
| 数据表 | qms\_ + 业务 + 复数/名词，小写下划线 | qms\_inspection\_order |
| 字段 | 小写下划线，语义清晰 | inspection\_type、defect\_qty |
| 主键 | 统一 id | id |
| 业务编码 | \*\_code / \*\_no，唯一索引 | supplier\_code、ncr\_no |
| 索引 | idx\_字段 / uk\_字段 | idx\_supplier\_id、uk\_username |
| 接口路径 | /api/模块/资源/动作 | /api/iqc/order/judge |
| 权限点 | 模块:资源:动作 | iqc:order:judge |

## 13.2  代表表建表语句（节选）

完整脚本见 qms\_schema.sql。以下为检验单表与检验结果表节选，用以示范建表规范（无物理外键、审计字段、索引）。

```sql
CREATE TABLE `qms_inspection_order` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
  `order_no` VARCHAR(64) NOT NULL COMMENT '检验单号',
  `inspection_type` VARCHAR(16) NOT NULL COMMENT 'IQC/IPQC/FQC/OQC/FAI/PATROL',
  `ref_type` VARCHAR(32) NULL COMMENT '来源类型',
  `ref_id` BIGINT UNSIGNED NULL COMMENT '来源ID',
  `product_id` BIGINT UNSIGNED NULL COMMENT '产品ID',
  `material_id` BIGINT UNSIGNED NULL COMMENT '物料ID',
  `lot_id` BIGINT UNSIGNED NULL COMMENT '来料批次ID',
  `process_id` BIGINT UNSIGNED NULL COMMENT '工序ID',
  `order_qty` DECIMAL(18,4) NULL DEFAULT 0 COMMENT '送检数量',
  `sample_qty` DECIMAL(18,4) NULL DEFAULT 0 COMMENT '抽样数量',
  `inspector_id` BIGINT UNSIGNED NULL COMMENT '检验员',
  `inspect_date` DATE NULL COMMENT '检验日期',
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1待检 2检验中 3已完成 4已关闭',
  `result` TINYINT NULL COMMENT '1合格 2不合格 3让步',
  `remark` VARCHAR(255) NULL COMMENT '备注',
  `created_by` BIGINT UNSIGNED NULL, `updated_by` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_inspection_type` (`inspection_type`),
  KEY `idx_status` (`status`),
  KEY `idx_inspector_id` (`inspector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='检验单表';
```

## 13.3  需求—模块—表 追踪矩阵

表 13-2  需求追踪矩阵

| 需求编号 | 模块 | 关联数据表 |
| --- | --- | --- |
| QC-1 | M04 | qms\_incoming\_lot / qms\_inspection\_order / qms\_inspection\_result |
| QC-2 | M05 | qms\_inspection\_order / qms\_line\_stop |
| QC-3 | M06 | qms\_inspection\_order / qms\_inspection\_result |
| QC-4 | M07,M08 | qms\_nonconformance / qms\_complaint / qms\_8d\_report / qms\_capa |
| QC-5 | M09 | qms\_lab\_sample / qms\_test\_task / qms\_test\_result / qms\_equipment |
| QC-6 | M03,M10,M13 | qms\_inspection\_standard / qms\_document / qms\_quality\_stat |
| QC-7 | M12 | qms\_supplier\_assess / qms\_supplier\_improve |
| QE-1 | M08 | qms\_8d\_report / qms\_capa |
| QE-2 | M11,M03 | qms\_npi\_project / qms\_inspection\_standard |
| QE-3 | M05,M13 | qms\_line\_stop / qms\_quality\_stat |
| QE-4 | M08,M10 | qms\_complaint / qms\_audit\_record |
| QE-5 | M12 | qms\_supplier\_assess / qms\_supplier\_improve |
| QE-6 | M09 | qms\_test\_task / qms\_test\_result |
| QE-7 | M03,M10 | qms\_inspection\_standard / qms\_document |
| QE-8 | M13 | qms\_quality\_stat / qms\_kpi\_target |

— 文档结束 —
