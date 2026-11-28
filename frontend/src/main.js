import { createSSRApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import permission from './utils/permission';
import { setupRouteGuard } from './utils/route-guard';

export function createApp() {
  const app = createSSRApp(App);
  app.use(createPinia());
  app.directive('perm', permission);
  setupRouteGuard(app);
  return { app };
}
