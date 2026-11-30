import { useAuthStore } from '../store/auth';

const PUBLIC_PAGES = new Set(['pages/login/index']);

function pathOf(url = '') {
  return String(url).split('?')[0].replace(/^\//, '');
}

function menuComponents(nodes, result = []) {
  (nodes || []).forEach((item) => {
    if (item.component) result.push(pathOf(item.component));
    if (item.children?.length) menuComponents(item.children, result);
  });
  return result;
}

function requirePermission(path, auth) {
  if (path === 'pages/workbench/index' || path === 'pages/profile/index') return true;

  const components = menuComponents(auth.menuTree);
  if (components.includes(path)) return true;

  const permissions = auth.permissions || [];
  if (path.startsWith('pages/system/')) return permissions.includes('system:menu:view');
  if (path.startsWith('pages/base/')) return permissions.includes('base:menu:view');
  if (path.startsWith('pages/std/')) return permissions.includes('std:menu:view');
  if (path.startsWith('pages/iqc/')) return permissions.includes('iqc:menu:view');
  if (path === 'pages/ipqc/index') return permissions.includes('ipqc:menu:view');
  if (path === 'pages/fqc/index') return permissions.includes('fqc:menu:view');
  if (path === 'pages/ncr/index') return permissions.includes('ncr:menu:view');
  if (path === 'pages/complaint/index') return permissions.includes('cmp:menu:view');
  if (path === 'pages/lab/index') return permissions.includes('lab:menu:view');
  if (path === 'pages/document/index') return permissions.includes('doc:menu:view');
  if (path === 'pages/npi/index') return permissions.includes('npi:menu:view');
  if (path === 'pages/supplier-quality/index') return permissions.includes('sup:menu:view');
  if (path === 'pages/quality-dashboard/index') return permissions.includes('stat:menu:view');
  if (path === 'pages/report/index') return permissions.includes('report:menu:view');
  return true;
}

function redirect(url, message) {
  uni.showToast({ title: message, icon: 'none' });
  uni.redirectTo({ url });
}

export function setupRouteGuard(app) {
  uni.addInterceptor('navigateTo', {
    invoke(args) {
      return guard(args.url);
    }
  });
  uni.addInterceptor('redirectTo', {
    invoke(args) {
      return guard(args.url);
    }
  });
  uni.addInterceptor('reLaunch', {
    invoke(args) {
      return guard(args.url);
    }
  });

  function guard(url) {
    const path = pathOf(url);
    if (!path || PUBLIC_PAGES.has(path)) return true;

    const auth = useAuthStore();
    if (!auth.token) {
      redirect('/pages/login/index', '请先登录');
      return false;
    }
    if (!auth.permissions?.length) return true;

    if (!requirePermission(path, auth)) {
      redirect('/pages/workbench/index', '无菜单权限');
      return false;
    }
    return true;
  }

  app.config.globalProperties.$routeGuardInstalled = true;
}
