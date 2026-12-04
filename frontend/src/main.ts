import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'
import elementTurkish from 'element-plus/es/locale/lang/tr'
import 'element-plus/dist/index.css'
import './assets/theme.css'
import './assets/main.css'

import App from './App.vue'
import router from './router'
import { setUnauthorizedHandler } from './api/http'
import { useAuthStore } from './stores/auth'

const app = createApp(App)

app.use(createPinia())
app.use(router)
// Element Plus with its Turkish locale (D-45, D-55).
app.use(ElementPlus, { locale: elementTurkish })

// A 401 means the session is gone: forget the user and go to the login screen (D-77).
setUnauthorizedHandler(() => {
  useAuthStore().forget()
  const current = router.currentRoute.value

  if (current.meta.requiresAuth) {
    router.push({ name: 'login', query: { redirect: current.fullPath } })
  }
})

app.mount('#app')
