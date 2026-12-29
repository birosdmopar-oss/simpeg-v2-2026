/**
 * Push web FCM (PRD Fase 6 §7.4 F6-13, MAKE-066) — pengganti `register_fb_token` legacy [K `header.php:59`]: setelah login
 * dan izin notifikasi diberikan, token FCM perangkat didaftarkan ke backend setiap aplikasi dimuat (backend
 * memperpanjang masa berlaku 1 minggu); saat Keluar token dilepas [V2].
 *
 * - Konfigurasi web Firebase dari env Vite `VITE_FIREBASE_*` (proyek yang sama dengan legacy, PN-3); bukan rahasia, tetapi
 *   tidak disalin dari `header.php` legacy. Konfigurasi kosong → fitur nonaktif tanpa galat (mis. lokal/CI).
 * - SDK modular `@firebase/app` + `@firebase/messaging` dimuat dinamis (tidak masuk bundle awal); service worker
 *   `public/firebase-messaging-sw.js` menampilkan notifikasi dan membuka `data.link`.
 * - Izin browser hanya diminta dari klik pengguna ({@link aktifkanNotifikasiPush}, banner `NotifikasiPushShell`).
 * - Keluar (review MAKE-066 P2): menunggu pendaftaran yang masih berjalan, `DELETE` ke server, lalu `deleteToken` di klien — masing-
 *   masing dibatasi {@link BATAS_LEPAS_MS} agar tombol Keluar tidak tertahan. Sesi berakhir (refresh gagal): hanya
 *   `deleteToken` di klien ({@link hapusTokenPushLokal}); token server tetap sampai dilepas/dibuang FCM.
 * - Kegagalan apa pun (browser tanpa dukungan, jaringan, FCM) tidak pernah menggagalkan alur aplikasi; token tidak pernah
 *   dicatat ke konsol.
 */
import { fcmTokenService } from '../services/fcmToken.service'

export interface KonfigurasiFirebaseWeb {
  apiKey: string
  authDomain?: string
  projectId: string
  messagingSenderId: string
  appId: string
  vapidKey: string
}

export type IzinNotifikasi = NotificationPermission | 'tidak-didukung'

export const SW_PATH = '/firebase-messaging-sw.js'

const NAMA_APP = 'simpeg-push'

const KUNCI_NANTI = 'integrasi-notifikasi-push-nanti'

/** Batas tunggu tiap langkah pelepasan token saat Keluar (ms). */
export const BATAS_LEPAS_MS = 3000

type Messaging = import('@firebase/messaging').Messaging

let tokenAktif: string | null = null
/** CR-310: token yang sudah berhasil dikirim ke server pada sesi ini — tidak dikirim ulang selama tidak berubah. */
let tokenTerkirim: string | null = null
let messagingAktif: Messaging | null = null
let pendaftaran: Promise<boolean> | null = null

/** Jeda dan jumlah percobaan {@link pulihkanTokenPush}. */
const JEDA_PULIH_MS = 60_000
const MAKS_PULIH = 5
let putaranPulih = 0
let pewaktuPulih: ReturnType<typeof setTimeout> | undefined

/** Percobaan ulang dihentikan begitu token dilepas, supaya perangkat tidak terdaftar lagi di tengah Keluar. */
function batalkanPulih(): void {
  putaranPulih++
  clearTimeout(pewaktuPulih)
}

/**
 * CR-379: Keluar gagal sesudah token dilepas → daftarkan lagi. Server yang sedang galat biasanya juga menolak pendaftaran,
 * jadi dicoba lagi tiap menit (paling banyak {@link MAKS_PULIH} kali) selama pengguna masih masuk.
 */
export async function pulihkanTokenPush(masihMasuk: () => boolean, sisa = MAKS_PULIH): Promise<void> {
  const putaran = putaranPulih
  if ((await daftarkanTokenPush()) || sisa <= 1 || izinNotifikasi() !== 'granted') return
  if (putaran !== putaranPulih) return
  clearTimeout(pewaktuPulih)
  pewaktuPulih = setTimeout(() => {
    if (masihMasuk()) void pulihkanTokenPush(masihMasuk, sisa - 1)
  }, JEDA_PULIH_MS)
}

/** Selesai dalam `ms` atau berhenti menunggu (hasil `undefined`); galat ditelan. */
async function denganBatas<T>(kerja: Promise<T>, ms: number): Promise<T | undefined> {
  let pewaktu: ReturnType<typeof setTimeout> | undefined
  try {
    return await Promise.race([kerja, new Promise<undefined>((selesai) => (pewaktu = setTimeout(() => selesai(undefined), ms)))])
  } catch {
    return undefined
  } finally {
    clearTimeout(pewaktu)
  }
}

function env(nama: string): string {
  return String((import.meta.env as Record<string, unknown>)[nama] ?? '').trim()
}

/** Konfigurasi web Firebase dari env Vite; null bila ada nilai wajib yang kosong. */
export function konfigurasiFirebase(): KonfigurasiFirebaseWeb | null {
  const k = {
    apiKey: env('VITE_FIREBASE_API_KEY'),
    authDomain: env('VITE_FIREBASE_AUTH_DOMAIN') || undefined,
    projectId: env('VITE_FIREBASE_PROJECT_ID'),
    messagingSenderId: env('VITE_FIREBASE_MESSAGING_SENDER_ID'),
    appId: env('VITE_FIREBASE_APP_ID'),
    vapidKey: env('VITE_FIREBASE_VAPID_KEY'),
  }

  return k.apiKey && k.projectId && k.messagingSenderId && k.appId && k.vapidKey ? k : null
}

/** Browser mendukung push web dan konfigurasi tersedia. */
export function pushDidukung(): boolean {
  return (
    konfigurasiFirebase() !== null &&
    typeof window !== 'undefined' &&
    'Notification' in window &&
    'PushManager' in window &&
    typeof navigator !== 'undefined' &&
    'serviceWorker' in navigator
  )
}

export function izinNotifikasi(): IzinNotifikasi {
  return pushDidukung() ? Notification.permission : 'tidak-didukung'
}

async function ambilToken(konfigurasi: KonfigurasiFirebaseWeb): Promise<string> {
  const [{ getApp, getApps, initializeApp }, { getMessaging, getToken }] = await Promise.all([
    import('@firebase/app'),
    import('@firebase/messaging'),
  ])
  const { vapidKey, ...opsiApp } = konfigurasi
  const app = getApps().some((a) => a.name === NAMA_APP) ? getApp(NAMA_APP) : initializeApp(opsiApp, NAMA_APP)
  const registrasi = await navigator.serviceWorker.register(SW_PATH)
  const messaging = getMessaging(app)
  messagingAktif = messaging

  return getToken(messaging, { vapidKey, serviceWorkerRegistration: registrasi })
}

/**
 * Daftarkan token perangkat ke backend bila izin sudah diberikan (dipanggil setiap aplikasi dimuat setelah login).
 *
 * @returns true bila token terdaftar
 */
export function daftarkanTokenPush(): Promise<boolean> {
  const konfigurasi = konfigurasiFirebase()

  if (konfigurasi === null || izinNotifikasi() !== 'granted') return Promise.resolve(false)
  // CR-310: pendaftaran yang sedang berjalan dipakai bersama, bukan dimulai dua kali.
  if (pendaftaran !== null) return pendaftaran

  const kerja = (async (): Promise<boolean> => {
    try {
      const token = await ambilToken(konfigurasi)
      if (!token) return false
      // Token dicatat sebelum POST supaya Keluar di tengah pendaftaran tetap melepasnya.
      tokenAktif = token
      // CR-310: token yang sama sudah tercatat di server pada sesi ini → tanpa POST ulang.
      if (token === tokenTerkirim) return true
      await fcmTokenService.daftar(token)
      tokenTerkirim = token
      return true
    } catch {
      console.warn('[notifikasi-push] pendaftaran token push gagal; aplikasi tetap berjalan.')
      return false
    }
  })()

  pendaftaran = kerja
  void kerja.finally(() => {
    if (pendaftaran === kerja) pendaftaran = null
  })

  return kerja
}

/** Minta izin notifikasi (WAJIB dari klik pengguna) lalu daftarkan token bila diizinkan. */
export async function aktifkanNotifikasiPush(): Promise<IzinNotifikasi> {
  if (!pushDidukung()) return 'tidak-didukung'

  let izin: NotificationPermission
  try {
    izin = await Notification.requestPermission()
  } catch {
    return Notification.permission
  }

  if (izin === 'granted') await daftarkanTokenPush()
  return izin
}

/** Lepas token perangkat ini dari akun (dipanggil saat Keluar, sebelum sesi diakhiri). Gagal/lambat → diabaikan. */
export async function lepasTokenPush(): Promise<void> {
  batalkanPulih()
  if (pendaftaran !== null) await denganBatas(pendaftaran, BATAS_LEPAS_MS)

  const token = tokenAktif
  tokenAktif = null
  tokenTerkirim = null

  // Gagal/timeout: token server tetap tercatat untuk akun ini sampai dilepas lagi atau dibuang karena tidak sah di FCM;
  // token di klien tetap dihapus sehingga perangkat tidak menerima push lagi.
  if (token !== null) await denganBatas(fcmTokenService.lepas(token), BATAS_LEPAS_MS)
  await hapusTokenPushLokal()
}

/** Hapus token FCM di klien (`deleteToken`) — saat Keluar dan saat sesi berakhir (refresh gagal). Gagal → diabaikan. */
export async function hapusTokenPushLokal(): Promise<void> {
  batalkanPulih()
  const messaging = messagingAktif
  messagingAktif = null
  tokenAktif = null
  tokenTerkirim = null

  if (messaging === null) return

  await denganBatas(
    import('@firebase/messaging').then(({ deleteToken }) => deleteToken(messaging)),
    BATAS_LEPAS_MS,
  )
}

/** Pengguna memilih "Nanti" pada banner izin — disimpan per browser; gagal akses penyimpanan → tidak fatal. */
export function sudahDitunda(): boolean {
  try {
    return window.localStorage.getItem(KUNCI_NANTI) === '1'
  } catch {
    return false
  }
}

export function tandaiDitunda(): void {
  try {
    window.localStorage.setItem(KUNCI_NANTI, '1')
  } catch {
    // Penyimpanan tidak tersedia → banner bisa tampil lagi pada muat berikutnya.
  }
}

/** Untuk test. */
export function _resetNotifikasiPush(): void {
  batalkanPulih()
  tokenAktif = null
  tokenTerkirim = null
  messagingAktif = null
  pendaftaran = null
}
