<script setup lang="ts">
/**
 * Pengingat persetujuan cuti setelah login (PRD §6.4.7, keputusan Horii 28-10): dipasang sekali di shell, jadi tampil di
 * halaman mana pun yang pertama dibuka setelah login — bukan hanya halaman Cuti. Sekali per sesi tab (sessionStorage;
 * dikosongkan saat Keluar), hanya role Cuti dan bukan sesi wajib ganti password. Daftar dari `GET cuti/pengingat`;
 * gagal dimuat → diam (antrean tetap ada di tab Monitoring, filter "Perlu tindakan saya" — CR-305).
 * Fase 7 (MAKE-083, keputusan Horii 10-11): tampil lewat antrean dialog (`minta('pengingat-cuti')`), sesudah form digital
 * dan sebelum popup konten.
 */
import { defineAsyncComponent, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { useAntreanDialog } from '@/shared/composables/antreanDialog'

import { sudahDitampilkan, tandaiDitampilkan } from '../composables/pengingatCuti'
import { CUTI_ROLES } from '../roles'
import { LAYANAN_ROUTE } from '../routes.layanan'
import { cutiService } from '../services/cuti.service'
import type { CutiItem } from '../types'

const auth = useAuthStore()
const router = useRouter()

const open = ref(false)
// CR-330 (N8): dialog baru diunduh dan dipasang saat pertama kali dibuka (ada pengingat); sesudah itu tetap terpasang.
const PengingatCutiDialog = defineAsyncComponent(() => import('./PengingatCutiDialog.vue'))
const pernahBuka = ref(false)
const items = ref<CutiItem[]>([])
const error = ref('')
const busyId = ref<number | null>(null)
const { daftar } = useAntreanDialog()
// CR-118: daftar sinkron di setup (sebelum fetch) supaya urutan antrean deterministik.
const peserta =
  auth.role !== null && CUTI_ROLES.includes(auth.role) && !auth.mustChangePassword && !sudahDitampilkan() ? daftar('pengingat-cuti') : null
let selesai: (() => void) | null = null

watch(open, (buka) => {
  if (buka) pernahBuka.value = true
  if (!buka && selesai) {
    selesai()
    selesai = null
  }
})

async function muat(): Promise<void> {
  if (peserta === null) return
  try {
    const hasil = await cutiService.pengingat()
    tandaiDitampilkan()
    if (hasil.items.length === 0) return peserta.batal()
    items.value = hasil.items
    selesai = await peserta.minta()
    open.value = true
  } catch {
    peserta.batal()
    // Abaikan: pengingat hanya kemudahan.
  }
}

function proses(row: CutiItem): void {
  open.value = false
  void router.push({ name: LAYANAN_ROUTE.CUTI_DETAIL, params: { id: row.id } })
}

/** CR-305: buka Monitoring dengan filter "Perlu tindakan saya" aktif. */
function keMonitoring(): void {
  open.value = false
  void router.push({ name: LAYANAN_ROUTE.CUTI, query: { tab: 'monitoring', tindakan: '1' } })
}

async function tunda(row: CutiItem): Promise<void> {
  busyId.value = row.id
  error.value = ''
  try {
    await cutiService.tunda(row.id)
    items.value = items.value.filter((p) => p.id !== row.id)
    if (items.value.length === 0) open.value = false
  } catch (e) {
    error.value = describeApiError(e).message
  } finally {
    busyId.value = null
  }
}

onMounted(() => void muat())
</script>

<template>
  <PengingatCutiDialog v-if="pernahBuka" v-model:open="open" :items="items" :busy-id="busyId" :error="error" @proses="proses" @tunda="tunda" @monitoring="keMonitoring" />
</template>
