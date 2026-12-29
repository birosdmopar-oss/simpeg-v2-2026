<script lang="ts">
/**
 * CR-333: selang cek ulang popup form digital/survei selama sesi login dan tab terlihat (putusan Horii 20-12: 15 menit).
 */
export const INTERVAL_CEK_POPUP_MS = 15 * 60_000

/** Keadaan popup per sesi login (CR-310/CR-333); kuncinya objek pengguna di store (berganti saat login/keluar). */
interface SesiPopup {
  /** Waktu cek terakhir dimulai (ms epoch). */
  terakhir: number
  /** Id form digital yang sudah tampil di sesi ini. */
  form: Set<number>
  /** Kunci tagihan SKL (`jenis_rwy:id_rwy`) yang sudah tampil di sesi ini. */
  skl: Set<string>
}
const sesiPopup = new WeakMap<object, SesiPopup>()
</script>

<script setup lang="ts">
/**
 * Host dialog interaksi di shell (Q7-40): form digital (MAKE-083) dan Survei Kepuasan Layanan (MAKE-084) tampil di halaman
 * mana pun yang pertama dibuka (legacy memuatnya di `views/template/footer.php:196` pada setiap halaman).
 *
 * - Diam (tanpa request) bila `ACTIVE_PHASE` < {@link FASE_INTERAKSI} atau sesi wajib ganti password. Form digital untuk role
 *   2/6/7, SKL untuk role 2/6 (Q7-23); role lain tanpa request.
 * - Memuat `form-digital/saya` dan `survei-layanan/saya` saat sesi dimulai, lalu (CR-333) dicek ulang tiap
 *   {@link INTERVAL_CEK_POPUP_MS} selama tab terlihat: tab tersembunyi → timer dijeda; terlihat lagi → dicek bila sudah jatuh
 *   tempo, selain itu dijadwalkan sisa waktunya. Kerangka yang dipasang ulang di sesi yang sama melanjutkan jadwal sesi itu
 *   (CR-310), tidak memuat ulang. Timer berhenti saat sesi berakhir (logout/`clearSession`, CR-325) atau host dilepas.
 * - Hanya tagihan yang BELUM pernah tampil di sesi ini yang masuk antrean; yang sudah tampil (ditutup/diisi) tidak muncul lagi.
 * - Peserta antrean didaftarkan sinkron sebelum fetch (CR-118); ada isi → `minta()`, kosong/galat → `batal()`; antrean menjamin
 *   form digital tampil lebih dulu dan SKL terakhir (urutan legacy). Giliran dilepas setelah butir terakhir. Tagihan baru
 *   yang datang selagi dialognya sedang tampil/menunggu giliran ditambahkan ke ujung dialog itu.
 */
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { SKL_PENGISI_ROLES } from '@/features/survei-layanan/roles'
import { surveiLayananService } from '@/features/survei-layanan/services/surveiLayanan.service'
import type { TagihanSkl } from '@/features/survei-layanan/types'
import { useAntreanDialog, type PesertaDialog } from '@/shared/composables/antreanDialog'
import { ACTIVE_PHASE } from '@/shared/layouts/nav.config'

import { FASE_INTERAKSI, FORM_DIGITAL_PENGISI_ROLES } from '../roles'
import { formDigitalService } from '../services/formDigital.service'
import type { FormSaya } from '../types'

// CR-330 (N8): kedua dialog hanya tampil bila ada form/survei yang menunggu → chunk-nya baru diunduh saat itu.
const FormIsianDialog = defineAsyncComponent(() => import('./FormIsianDialog.vue'))
const SurveiLayananDialog = defineAsyncComponent(() => import('@/features/survei-layanan/components/SurveiLayananDialog.vue'))

const props = withDefaults(defineProps<{ fase?: number }>(), { fase: ACTIVE_PHASE })

const auth = useAuthStore()
const { daftar } = useAntreanDialog()

const bolehTampil = props.fase >= FASE_INTERAKSI && !auth.mustChangePassword
const bolehForm = bolehTampil && auth.role !== null && FORM_DIGITAL_PENGISI_ROLES.includes(auth.role)
const bolehSkl = bolehTampil && auth.role !== null && SKL_PENGISI_ROLES.includes(auth.role)
// CR-118: daftar SINKRON di setup (sebelum fetch) supaya urutan antrean deterministik.
let pesertaForm: PesertaDialog | null = bolehForm ? daftar('form-digital') : null
let pesertaSkl: PesertaDialog | null = bolehSkl ? daftar('skl') : null

const antrean = ref<FormSaya[]>([])
const skl = ref<TagihanSkl[]>([])
const giliranForm = ref(false)
const giliranSkl = ref(false)
const pesan = ref('')
/** Bagian sedang dikerjakan (memuat / menunggu giliran / tampil): cek berikutnya hanya menambah ke ujungnya. */
let sibukForm = false
let sibukSkl = false
let memuatForm = false
let memuatSkl = false
let lepasForm: (() => void) | null = null
let lepasSkl: (() => void) | null = null

const pengguna = auth.user
const sesi: SesiPopup | null = pengguna === null ? null : (sesiPopup.get(pengguna) ?? null)
let keadaan: SesiPopup | null = sesi
let timer: ReturnType<typeof setTimeout> | null = null
let berhenti = false

const aktif = computed<FormSaya | undefined>(() => (giliranForm.value ? antrean.value[0] : undefined))
const kunciSkl = (t: TagihanSkl): string => `${t.jenis_rwy}:${t.id_rwy}`

// "Sudah tampil" dicatat saat dialog benar-benar tampil, bukan saat diantrekan.
watch(aktif, (f) => {
  if (f) keadaan?.form.add(f.id)
})
watch([giliranSkl, skl], ([g, daftarSkl]) => {
  if (g) for (const t of daftarSkl) keadaan?.skl.add(kunciSkl(t))
})

async function muatForm(): Promise<void> {
  if (!bolehForm || memuatForm || keadaan === null) return
  const s = keadaan
  const peserta = sibukForm ? null : (pesertaForm ?? daftar('form-digital'))
  pesertaForm = null
  sibukForm = true
  memuatForm = true
  try {
    const rows = await formDigitalService.saya()
    if (berhenti) return peserta?.batal()
    const ada = new Set(antrean.value.map((f) => f.id))
    const baru = rows.filter((f) => !s.form.has(f.id) && !ada.has(f.id))
    if (baru.length > 0) antrean.value = [...antrean.value, ...baru]
    if (peserta === null) return
    if (baru.length === 0) {
      sibukForm = false
      return peserta.batal()
    }
    memuatForm = false
    lepasForm = await peserta.minta()
    giliranForm.value = true
  } catch (e) {
    if (peserta !== null) {
      sibukForm = false
      peserta.batal()
    }
    if (import.meta.env.DEV) console.warn('[form-digital] daftar form gagal dimuat', e)
  } finally {
    memuatForm = false
  }
}

async function muatSkl(): Promise<void> {
  if (!bolehSkl || memuatSkl || keadaan === null) return
  const s = keadaan
  const peserta = sibukSkl ? null : (pesertaSkl ?? daftar('skl'))
  pesertaSkl = null
  sibukSkl = true
  memuatSkl = true
  try {
    const rows = await surveiLayananService.saya()
    if (berhenti) return peserta?.batal()
    const ada = new Set(skl.value.map(kunciSkl))
    const baru = rows.filter((t) => !s.skl.has(kunciSkl(t)) && !ada.has(kunciSkl(t)))
    if (baru.length > 0) skl.value = [...skl.value, ...baru]
    if (peserta === null) return
    if (baru.length === 0) {
      sibukSkl = false
      return peserta.batal()
    }
    memuatSkl = false
    lepasSkl = await peserta.minta()
    giliranSkl.value = true
  } catch (e) {
    if (peserta !== null) {
      sibukSkl = false
      peserta.batal()
    }
    if (import.meta.env.DEV) console.warn('[survei-layanan] daftar survei gagal dimuat', e)
  } finally {
    memuatSkl = false
  }
}

function selesai(info: string | null): void {
  if (info) pesan.value = info
  antrean.value = antrean.value.slice(1)
  if (antrean.value.length === 0) {
    giliranForm.value = false
    sibukForm = false
    lepasForm?.()
    lepasForm = null
  }
}

function sklSelesai(): void {
  skl.value = []
  giliranSkl.value = false
  sibukSkl = false
  lepasSkl?.()
  lepasSkl = null
}

const tersembunyi = (): boolean => typeof document !== 'undefined' && document.visibilityState === 'hidden'

function cek(): void {
  if (berhenti || keadaan === null) return
  keadaan.terakhir = Date.now()
  void muatForm()
  void muatSkl()
  jadwalkan()
}

function lepasTimer(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
}

/** Jadwalkan cek berikutnya pada `terakhir + INTERVAL`; jatuh tempo → cek sekarang. Tab tersembunyi → tanpa timer. */
function jadwalkan(): void {
  lepasTimer()
  if (berhenti || keadaan === null || tersembunyi()) return
  const sisa = keadaan.terakhir + INTERVAL_CEK_POPUP_MS - Date.now()
  if (sisa <= 0) return cek()
  timer = setTimeout(cek, sisa)
}

function saatVisibilitas(): void {
  if (tersembunyi()) lepasTimer()
  else jadwalkan()
}

function hentikan(): void {
  berhenti = true
  lepasTimer()
  if (typeof document !== 'undefined') document.removeEventListener('visibilitychange', saatVisibilitas)
}

// CR-325: sesi berakhir (Keluar, refresh gagal, 401, ganti password) → objek pengguna berganti/null → timer berhenti.
watch(
  () => auth.user,
  (u) => {
    if (u !== pengguna) hentikan()
  },
  { flush: 'sync' },
)

onMounted(() => {
  if (!bolehForm && !bolehSkl) return
  if (sesi === null) {
    // Sesi baru: selalu dimuat saat itu (walau tab tersembunyi); sesudahnya mengikuti jadwal.
    keadaan = { terakhir: 0, form: new Set(), skl: new Set() }
    if (pengguna !== null) sesiPopup.set(pengguna, keadaan)
  } else if (tersembunyi() || Date.now() - sesi.terakhir < INTERVAL_CEK_POPUP_MS) {
    // CR-310: kerangka dipasang ulang di sesi yang sama → lanjutkan jadwal sesi, tanpa memuat sebelum jatuh tempo.
    pesertaForm?.batal()
    pesertaSkl?.batal()
    pesertaForm = pesertaSkl = null
  }
  document.addEventListener('visibilitychange', saatVisibilitas)
  if (sesi === null) cek()
  else jadwalkan()
})

onBeforeUnmount(hentikan)
</script>

<template>
  <FormIsianDialog v-if="aktif" :key="aktif.id" :form="aktif" @selesai="selesai" />
  <SurveiLayananDialog v-if="giliranSkl && skl.length > 0" :tagihan="skl" @selesai="sklSelesai" />
  <p v-if="pesan" class="sr-only" role="status" data-testid="form-isian-info">{{ pesan }}</p>
</template>
