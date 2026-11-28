# QMS Frontend

技术栈：uni-app + Vue 3 + Vite。

## 目录

- `src/pages`：登录、工作台、M01 系统管理、M02 基础数据、M03 检验标准、M04 IQC、M05 IPQC、M06 FQC/OQC 成品检验放行、M07 NCR/MRB 处置与 M08 客诉/8D/CAPA 闭环。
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
