# 品质管理系统（QMS）

项目依据《品质管理系统QMS软件开发文档》实施，技术栈固定为 PHP 8.0、ThinkPHP 8、MySQL 8.0、uni-app、Vue 3 和 Vite。

## 目录结构

```text
backend/
  app/
    controller/   控制器
    service/      业务服务
    model/        数据模型
    middleware/   鉴权、权限、日志、跨域
    validate/     参数验证
    common/       响应、分页、上下文
    command/      命令行任务
    exception/    统一异常
  config/         应用、数据库、缓存、日志
  route/          接口路由
  public/         入口与静态资源
  storage/        上传、导出、运行时文件
frontend/
  src/
    pages/        页面
    components/   公共组件
    api/          接口封装
    store/        Pinia 状态管理
    utils/        请求与权限指令
    static/       静态资源
  vite.config.js
database/         建表、初始化和迁移
docs/             需求 Markdown 与接口契约
```

## 当前实现

- 41 张数据库表及初始化数据。
- 登录、JWT、RBAC、数据范围和操作审计。
- M01 用户、角色、权限、部门、字典、编码规则、日志和附件管理。
- M02 供应商、物料、产品、客户、工序和不良代码 CRUD。
- M03 检验项目、AQL 抽样方案和 SIP 版本发布/作废。
- M04 来料批次、IQC 开单、抽样录入、自动判定、批次隔离和 NCR 转办。
- M05 首件确认、过程巡检、工单/产线任务、停线审批和恢复生产。
- M06 FQC 成品最终检验、OQC 出货检验、放行拦截和自动转 NCR。
- M07 NCR 列表、MRB 评审、五类处置执行、关闭闭环及 CAPA 只读关联。
- M08 客诉登记与回复、8D D1-D8 闭环、CAPA 验证有效关闭/无效退回。
- M09 样品接收与承认、测试结果录入、设备量具台账和校准预警闭环。
- M10 体系文件版本发布/作废、文件附件控制与稽核计划/记录闭环。
- M11 NPI 项目建档、EV/DV/PV/MP 阶段推进、样品评估、风险识别、试产跟进与生效 SIP 准入闭环。
- M12 供应商绩效加权评级、D 级整改预警、供应商回复与效果验证闭环。
- M13 日/周/月及整体/产品/工序/供应商多维品质统计、趋势、KPI 预警与管理看板。
- M14 检验汇总报表、不良台账、异步 XLSX 导出与任务状态查询。
- 118 条接口及 OpenAPI 1.14.0 契约，包含健康检查与发布运维能力。
- 部署与验收参见 `docs/deployment.md`、`docs/uat-checklist.md`。
- 提供数据库压缩备份、30 天保留策略及 50 并发性能验收脚本。
- uni-app H5 前端页面和权限菜单。

详细说明见 `backend/README.md`、`frontend/README.md` 和 `database/README.md`。
