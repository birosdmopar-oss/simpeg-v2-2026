/**
 * ISSUE-006 — halaman login: tautan "Lupa password?" hanya kalau VITE_PASSWORD_RESET_ENABLED=true (default tetap
 * "Hubungi Admin"), dan banner sukses untuk ?reason=password-changed|password-reset.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn() },
}))

import TurnstileWidget from '../components/TurnstileWidget.vue'
import { authService } from '../services/auth.service'
import LoginView from '../views/LoginView.vue'

const stub = { render: () => h('div') }

async function mountAt(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: stub },
      { path: '/login', name: 'login', component: LoginView },
      { path: '/lupa-password', name: 'forgot-password', component: stub },
    ],
  })
  await router.push(path)
  await router.isReady()
  return mount(LoginView, { global: { plugins: [router] } })
}

beforeEach(() => {
  setActivePinia(createPinia())
})

afterEach(() => {
  vi.unstubAllEnvs()
})

describe('LoginView — lupa password', () => {
  it.each([undefined, 'false', ''])('flag %s → tetap "Hubungi Admin", tanpa tautan', async (flag) => {
    vi.stubEnv('VITE_PASSWORD_RESET_ENABLED', flag)
    const wrapper = await mountAt('/login')

    expect(wrapper.get('[data-testid="login-forgot-contact-admin"]').text()).toContain('Hubungi Admin')
    expect(wrapper.find('[data-testid="login-forgot-link"]').exists()).toBe(false)
  })

  it('flag true → tautan "Lupa password?" ke /lupa-password', async () => {
    vi.stubEnv('VITE_PASSWORD_RESET_ENABLED', 'true')
    const wrapper = await mountAt('/login')

    const link = wrapper.get('[data-testid="login-forgot-link"]')
    expect(link.text()).toBe('Lupa password?')
    expect(link.attributes('href')).toBe('/lupa-password')
    expect(wrapper.find('[data-testid="login-forgot-contact-admin"]').exists()).toBe(false)
  })
})

describe('LoginView — banner ?reason=', () => {
  it.each([
    ['password-changed', 'Password berhasil diubah. Silakan masuk kembali dengan password baru.'],
    ['password-reset', 'Password berhasil direset. Silakan masuk dengan password baru.'],
  ])('%s → banner sukses', async (reason, message) => {
    const wrapper = await mountAt(`/login?reason=${reason}`)
    expect(wrapper.get('[data-testid="login-notice"]').text()).toBe(message)
  })

  it('reason lain / kosong → tanpa banner', async () => {
    expect((await mountAt('/login?reason=lainnya')).find('[data-testid="login-notice"]').exists()).toBe(false)
    expect((await mountAt('/login')).find('[data-testid="login-notice"]').exists()).toBe(false)
  })
})

describe('LoginView — isian username (DBV-010/CR-013)', () => {
  it('menerima username bebas akun non-pegawai: bukan keyboard angka, placeholder username atau NIP', async () => {
    const input = (await mountAt('/login')).get('input[name="username"]')
    expect(input.attributes('inputmode')).toBeUndefined()
    expect(input.attributes('placeholder')).toBe('Masukkan username atau NIP')
  })
})

describe('LoginView — login ditolak (CR-357, U-06)', () => {
  it('hanya banner galat; tidak muncul "Password wajib diisi" atau galat captcha', async () => {
    vi.mocked(authService.login).mockRejectedValue(new Error('ditolak'))
    const wrapper = await mountAt('/login')
    await wrapper.get('input[name="username"]').setValue('admin')
    await wrapper.get('input[name="password"]').setValue('salah-sekali')
    wrapper.findComponent(TurnstileWidget).vm.$emit('verified', 'token-uji')
    await wrapper.get('[data-testid="login-form"]').trigger('submit')
    await vi.waitFor(() => expect(wrapper.find('[data-testid="login-error-generic"]').exists()).toBe(true))
    await new Promise((r) => setTimeout(r, 20))
    await flushPromises()

    expect(wrapper.get<HTMLInputElement>('input[name="password"]').element.value).toBe('')
    expect(wrapper.text()).not.toMatch(/wajib|captcha gagal|verifikasi captcha/i)
  })
})
