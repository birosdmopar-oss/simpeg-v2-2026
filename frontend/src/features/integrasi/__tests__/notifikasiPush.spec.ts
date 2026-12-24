/**
 * MAKE-066 (F6-13) — composable push web: nonaktif tanpa konfigurasi/dukungan browser, izin hanya lewat aksi pengguna,
 * pendaftaran token memakai service worker `/firebase-messaging-sw.js` + VAPID dari env, lepas token saat Keluar, dan
 * kegagalan tidak pernah dilempar ke pemanggil. SDK Firebase dan API browser dipalsukan (tanpa jaringan).
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const fb = vi.hoisted(() => ({
  initializeApp: vi.fn((_opsi: unknown, nama: string) => ({ name: nama })),
  getApps: vi.fn((): { name: string }[] => []),
  getApp: vi.fn((nama: string) => ({ name: nama })),
  getMessaging: vi.fn(() => ({ messaging: true })),
  getToken: vi.fn(async (): Promise<string> => 'tok-perangkat'),
  deleteToken: vi.fn(async (): Promise<boolean> => true),
}))

vi.mock('@firebase/app', () => ({ initializeApp: fb.initializeApp, getApps: fb.getApps, getApp: fb.getApp }))
vi.mock('@firebase/messaging', () => ({ getMessaging: fb.getMessaging, getToken: fb.getToken, deleteToken: fb.deleteToken }))

const svc = vi.hoisted(() => ({ daftar: vi.fn(async () => 'baru'), lepas: vi.fn(async () => 1) }))
vi.mock('../services/fcmToken.service', () => ({ fcmTokenService: svc }))

import {
  _resetNotifikasiPush,
  aktifkanNotifikasiPush,
  BATAS_LEPAS_MS,
  daftarkanTokenPush,
  hapusTokenPushLokal,
  izinNotifikasi,
  konfigurasiFirebase,
  lepasTokenPush,
  pulihkanTokenPush,
  SW_PATH,
} from '../composables/notifikasiPush'

const registrasi = { scope: '/' }
let izin: NotificationPermission = 'default'
const requestPermission = vi.fn(async (): Promise<NotificationPermission> => izin)

function pasangEnv(lengkap = true): void {
  vi.stubEnv('VITE_FIREBASE_API_KEY', lengkap ? 'kunci-web-uji' : '')
  vi.stubEnv('VITE_FIREBASE_PROJECT_ID', 'proyek-uji')
  vi.stubEnv('VITE_FIREBASE_MESSAGING_SENDER_ID', '123')
  vi.stubEnv('VITE_FIREBASE_APP_ID', '1:123:web:abc')
  vi.stubEnv('VITE_FIREBASE_VAPID_KEY', 'vapid-uji')
}

beforeEach(() => {
  _resetNotifikasiPush()
  izin = 'default'
  vi.clearAllMocks()
  pasangEnv()
  vi.stubGlobal('Notification', {
    get permission() {
      return izin
    },
    requestPermission,
  })
  vi.stubGlobal('PushManager', function PushManager() {})
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { register: vi.fn(async () => registrasi) } })
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
  Reflect.deleteProperty(navigator, 'serviceWorker')
})

describe('konfigurasi & dukungan', () => {
  it('konfigurasi kosong → nonaktif dan tidak memanggil apa pun', async () => {
    pasangEnv(false)
    izin = 'granted'

    expect(konfigurasiFirebase()).toBeNull()
    expect(izinNotifikasi()).toBe('tidak-didukung')
    await expect(daftarkanTokenPush()).resolves.toBe(false)
    await expect(aktifkanNotifikasiPush()).resolves.toBe('tidak-didukung')
    expect(requestPermission).not.toHaveBeenCalled()
    expect(svc.daftar).not.toHaveBeenCalled()
  })

  it('browser tanpa service worker → tidak didukung', () => {
    Reflect.deleteProperty(navigator, 'serviceWorker')
    expect(izinNotifikasi()).toBe('tidak-didukung')
  })
})

describe('pendaftaran token', () => {
  it('izin belum diberikan → tidak mendaftar dan tidak meminta izin sendiri', async () => {
    await expect(daftarkanTokenPush()).resolves.toBe(false)
    expect(requestPermission).not.toHaveBeenCalled()
    expect(fb.getToken).not.toHaveBeenCalled()
  })

  it('izin diberikan → SW didaftarkan, getToken dengan VAPID + registrasi, token dikirim ke backend', async () => {
    izin = 'granted'

    await expect(daftarkanTokenPush()).resolves.toBe(true)

    expect(navigator.serviceWorker.register).toHaveBeenCalledWith(SW_PATH)
    expect(fb.initializeApp).toHaveBeenCalledWith(
      { apiKey: 'kunci-web-uji', authDomain: undefined, projectId: 'proyek-uji', messagingSenderId: '123', appId: '1:123:web:abc' },
      'simpeg-push',
    )
    expect(fb.getToken).toHaveBeenCalledWith({ messaging: true }, { vapidKey: 'vapid-uji', serviceWorkerRegistration: registrasi })
    expect(svc.daftar).toHaveBeenCalledWith('tok-perangkat')
  })

  it('aktifkan dari klik: minta izin lalu daftar; ditolak → tidak daftar', async () => {
    izin = 'granted'
    await expect(aktifkanNotifikasiPush()).resolves.toBe('granted')
    expect(requestPermission).toHaveBeenCalledOnce()
    expect(svc.daftar).toHaveBeenCalledOnce()

    izin = 'denied'
    await expect(aktifkanNotifikasiPush()).resolves.toBe('denied')
    expect(svc.daftar).toHaveBeenCalledOnce()
  })

  it('kegagalan FCM/backend ditelan dan token tidak dicatat ke konsol', async () => {
    izin = 'granted'
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    svc.daftar.mockRejectedValueOnce(new Error('jaringan'))

    await expect(daftarkanTokenPush()).resolves.toBe(false)
    expect(JSON.stringify(warn.mock.calls)).not.toContain('tok-perangkat')
    warn.mockRestore()
  })
})

describe('lepas saat Keluar (review MAKE-066 P2)', () => {
  it('Keluar: DELETE ke server lalu deleteToken di klien', async () => {
    izin = 'granted'
    await daftarkanTokenPush()

    await lepasTokenPush()

    expect(svc.lepas).toHaveBeenCalledWith('tok-perangkat')
    expect(fb.deleteToken).toHaveBeenCalledWith({ messaging: true })
  })

  it('Keluar sebelum pendaftaran selesai tetap melepas token', async () => {
    izin = 'granted'
    let lanjut: (t: string) => void = () => {}
    fb.getToken.mockImplementationOnce(() => new Promise<string>((r) => (lanjut = r)))

    const daftar = daftarkanTokenPush()
    const lepas = lepasTokenPush()
    await vi.waitFor(() => expect(fb.getToken).toHaveBeenCalled())
    lanjut('tok-lambat')
    await daftar
    await lepas

    expect(svc.lepas).toHaveBeenCalledWith('tok-lambat')
    expect(fb.deleteToken).toHaveBeenCalledOnce()
  })

  it('DELETE yang menggantung / gagal jaringan tidak menahan Keluar lebih dari batas', async () => {
    izin = 'granted'
    await daftarkanTokenPush()
    vi.useFakeTimers()
    svc.lepas.mockImplementationOnce(() => new Promise(() => {}))

    const lepas = lepasTokenPush()
    await vi.advanceTimersByTimeAsync(BATAS_LEPAS_MS + 10)

    await expect(lepas).resolves.toBeUndefined()
    expect(fb.deleteToken).toHaveBeenCalledOnce()
  })

  it('sesi berakhir: hapus token lokal saja tanpa memanggil server', async () => {
    izin = 'granted'
    await daftarkanTokenPush()

    await hapusTokenPushLokal()

    expect(fb.deleteToken).toHaveBeenCalledOnce()
    expect(svc.lepas).not.toHaveBeenCalled()
    await lepasTokenPush()
    expect(svc.lepas).not.toHaveBeenCalled()
  })

  it('melepas token terdaftar sekali; tanpa token tidak memanggil backend; gagal ditelan', async () => {
    await lepasTokenPush()
    expect(svc.lepas).not.toHaveBeenCalled()

    izin = 'granted'
    await daftarkanTokenPush()
    svc.lepas.mockRejectedValueOnce(new Error('401'))
    await expect(lepasTokenPush()).resolves.toBeUndefined()
    expect(svc.lepas).toHaveBeenCalledWith('tok-perangkat')

    await lepasTokenPush()
    expect(svc.lepas).toHaveBeenCalledOnce()
  })
})

describe('CR-310: token dikirim hanya bila belum terkirim di sesi ini atau berubah', () => {
  it('pendaftaran ulang dengan token yang sama tidak mengirim POST lagi', async () => {
    izin = 'granted'
    expect(await daftarkanTokenPush()).toBe(true)
    expect(await daftarkanTokenPush()).toBe(true)
    expect(await daftarkanTokenPush()).toBe(true)
    expect(svc.daftar).toHaveBeenCalledTimes(1)
    expect(svc.daftar).toHaveBeenCalledWith('tok-perangkat')
  })

  it('token berubah → dikirim lagi sekali', async () => {
    izin = 'granted'
    await daftarkanTokenPush()
    fb.getToken.mockResolvedValueOnce('tok-baru')
    await daftarkanTokenPush()
    fb.getToken.mockResolvedValue('tok-baru')
    await daftarkanTokenPush()
    expect(svc.daftar.mock.calls.map((c) => (c as unknown as [string])[0])).toEqual(['tok-perangkat', 'tok-baru'])
    fb.getToken.mockResolvedValue('tok-perangkat')
  })

  it('POST gagal → percobaan berikutnya mengirim lagi (belum tercatat terkirim)', async () => {
    izin = 'granted'
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    svc.daftar.mockRejectedValueOnce(new Error('jaringan'))
    expect(await daftarkanTokenPush()).toBe(false)
    expect(await daftarkanTokenPush()).toBe(true)
    expect(svc.daftar).toHaveBeenCalledTimes(2)
  })

  it('dua pendaftaran bersamaan berbagi satu proses (satu POST)', async () => {
    izin = 'granted'
    const [a, b] = await Promise.all([daftarkanTokenPush(), daftarkanTokenPush()])
    expect([a, b]).toEqual([true, true])
    expect(svc.daftar).toHaveBeenCalledTimes(1)
  })

  it('sesudah Keluar (token dilepas) atau sesi berakhir, sesi berikutnya mengirim lagi', async () => {
    izin = 'granted'
    await daftarkanTokenPush()
    await lepasTokenPush()
    await daftarkanTokenPush()
    expect(svc.daftar).toHaveBeenCalledTimes(2)
    await hapusTokenPushLokal()
    await daftarkanTokenPush()
    expect(svc.daftar).toHaveBeenCalledTimes(3)
  })

  it('CR-379: server masih galat sesudah Keluar gagal → dicoba lagi tiap menit selama masih masuk', async () => {
    izin = 'granted'
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    svc.daftar.mockRejectedValueOnce(new Error('503'))
    vi.useFakeTimers()
    let masuk = true
    try {
      await pulihkanTokenPush(() => masuk)
      expect(svc.daftar).toHaveBeenCalledTimes(1)
      await vi.advanceTimersByTimeAsync(60_000)
      expect(svc.daftar).toHaveBeenCalledTimes(2)
      await vi.advanceTimersByTimeAsync(600_000)
      expect(svc.daftar).toHaveBeenCalledTimes(2)

      _resetNotifikasiPush()
      svc.daftar.mockClear().mockRejectedValueOnce(new Error('503'))
      await pulihkanTokenPush(() => masuk)
      masuk = false
      await vi.advanceTimersByTimeAsync(600_000)
      expect(svc.daftar).toHaveBeenCalledTimes(1)
    } finally {
      vi.useRealTimers()
    }
  })

  it('CR-379: Keluar lagi membatalkan percobaan ulang, termasuk yang pendaftarannya sedang berjalan', async () => {
    izin = 'granted'
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    vi.useFakeTimers()
    svc.daftar.mockRejectedValueOnce(new Error('503'))
    await pulihkanTokenPush(() => true)
    await lepasTokenPush()
    await vi.advanceTimersByTimeAsync(600_000)
    expect(svc.daftar).toHaveBeenCalledTimes(1)

    let gagal: (e: Error) => void = () => undefined
    svc.daftar.mockImplementationOnce(() => new Promise<never>((_, tolak) => (gagal = tolak)))
    const pulih = pulihkanTokenPush(() => true)
    await vi.advanceTimersByTimeAsync(0)
    const lepas = lepasTokenPush()
    gagal(new Error('503'))
    await Promise.all([pulih, lepas])
    await vi.advanceTimersByTimeAsync(600_000)
    expect(svc.daftar).toHaveBeenCalledTimes(2)
  })
})
