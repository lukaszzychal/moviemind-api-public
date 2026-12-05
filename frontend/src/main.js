import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import './style.css'
import { createAppI18n } from './i18n'

const i18n = createAppI18n(localStorage.getItem('locale') || 'en')

const app = createApp(App)

app.use(router)
app.use(i18n)

router.isReady().then(() => {
    app.mount('#app')
})
