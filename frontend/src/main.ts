import { createPinia } from 'pinia'
import { createApp } from 'vue'

// CR-194 (D2): Inter self-host untuk seluruh aplikasi (OFL, tanpa CDN); dimuat sebelum main.css.
import '@fontsource-variable/inter'

import App from './App.vue'
import './assets/main.css'
import { handlePasswordChangeRequired } from './features/auth/passwordChangeRequired'
import { useAuthStore } from './features/auth/stores/auth.store'
import { hapusTokenPushLokal } from './features/integrasi/composables/notifikasiPush'
import { setAuthFailureHandler, setPasswordChangeRequiredHandler } from './lib/axios'
import router from './router'
import { prefetchRute } from './shared/layouts/prefetchRute'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)

// Refresh token gagal (sesi habis / dicabut): kosongkan store lalu ke halaman login (F0-09 + A-11).
setAuthFailureHandler(() => {
  // Token push web di perangkat ini dibuang (review MAKE-066 P2); DELETE server tidak mungkin tanpa sesi.
  void hapusTokenPushLokal()
  const current = router.currentRoute.value
  // CR-206: halaman login dimuat lebih dulu. Shell membekukan menu terakhir begitu sesi kosong (tanpa menu tanpa peran).
  if (current.name !== 'login') void prefetchRute(router, { name: 'login' })
  useAuthStore(pinia).clearSession()
  if (current.name !== 'login') {
    void router.push({ name: 'login', query: current.fullPath !== '/' ? { redirect: current.fullPath } : {} })
  }
})

// 403 password_change_required (wajib ganti password, termasuk password kedaluwarsa di tengah sesi, MAKE-028): ambil
// ulang user lalu ke /ganti-password, tanpa menunggu muat ulang halaman.
setPasswordChangeRequiredHandler(() => handlePasswordChangeRequired(useAuthStore(pinia), router))

app.mount('#app')
