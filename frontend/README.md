# QMS Frontend

技术栈：uni-app + Vue 3 + Vite。

## 目录

- `src/pages`：登录、工作台、M01 系统管理、M02 基础数据、M03 检验标准、M04 IQC、M05 IPQC、M06 FQC/OQC 成品检验放行、M07 NCR/MRB 处置、M08 客诉/8D/CAPA 闭环、M09 实验室测试/样品承认/设备校准、M10 体系文件/稽核、M11 NPI 项目、M12 供应商质量管理与 M13 品质数据看板。
- `src/components`：应用布局等公共组件。
- `src/api`：按模块拆分的接口封装。
- `src/store`：Pinia 用户态、权限和动态菜单。
- `src/utils`：`request.js`、权限指令和通用工具。
- `src/static`：静态资源。

## 启动

```powershell
npm install
npm run dev:h5
```

生产构建：

```powershell
npm run build:h5
```

默认 API 地址为 `http://127.0.0.1:8000`，可通过 `.env.local` 中的 `VITE_API_BASE_URL` 覆盖。

M09 页面位于 `src/pages/lab/index.vue`，按 `lab:sample:*`、`lab:task:*`、`lab:equip:*` 权限显示样品承认、测试结果录入和设备校准操作。

M10 页面位于 `src/pages/document/index.vue`，包含体系文件与稽核两个 Tab；文件发布和稽核报告均可直接上传附件，并按 `doc:*`、`audit:*` 权限显示操作。

M11 页面位于 `src/pages/npi/index.vue`，展示 EV/DV/PV/MP 阶段轨迹、完成准入缺项和 SIP 状态；新建从 EV 开始，编辑仅开放当前及下一阶段，并按 `npi:save` 权限显示推进与完成操作。

M12 页面位于 `src/pages/supplier-quality/index.vue`，包含绩效考核和整改闭环两个页签；展示加权总分、A/B/C/D 等级、低评级自动整改、截止预警、供应商回复和效果验证操作。

M13 页面位于 `src/pages/quality-dashboard/index.vue`，支持日期、日/周/月周期和整体/产品/工序/供应商维度筛选；展示良率与不良率汇总、趋势柱图、KPI 预警、不良 Top 排名及统计快照新鲜度。

M14 页面位于 `src/pages/report/index.vue`，支持检验汇总报表与不良台账筛选、异步任务提交与状态轮询、XLSX 文件下载；品质数据看板顶部可直接进入报表中心。
