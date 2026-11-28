import { createSSRApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import permission from './utils/permission'

export function createApp() {
  const app = createSSRApp(App)
  app.use(createPinia())
  app.directive('perm', permission)
  return { app }
}
