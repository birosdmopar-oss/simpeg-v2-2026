<script setup lang="ts">
/**
 * Rekap respons form digital (F-06, MAKE-083, role 1): tabel berhalaman dengan kolom dinamis dari SKEMA form (bukan dari
 * jawaban pertama), unit/satker, waktu isi (WIB), unduh XLSX (semua baris, audit di server) dan unduh berkas jawaban.
 * Isi jawaban dirender sebagai teks (menutup XSS legacy). Rekap baca-saja: tanpa kolom Aksi ⋮.
 */
import { ArrowLeft, Download, Paperclip } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiSearchInput, UiTableSkeleton } from '@/shared/ui'
import UiButton from '@/shared/ui/UiButton.vue'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'

import { FORM_DIGITAL_ROUTE } from '../routes'
import { formDigitalService } from '../services/formDigital.service'
import type { BarisRespons, KolomRespons } from '../types'

const props = defineProps<{ idForm: number }>()

const kolom = ref<KolomRespons[]>([])
const items = ref<BarisRespons[]>([])
const total = ref(0)
const page = ref(1)
const perPage = 20
const cari = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const mengunduh = ref(false)
const error = ref('')

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))

async function load(): Promise<void> {
  const saya = pemuat.mulai()
  loading.value = true
  error.value = ''
  try {
    const r = await formDigitalService.respons(props.idForm, { page: page.value, per_page: perPage, q: pemuat.cariBerlaku.value || undefined })
    if (!pemuat.terkini(saya)) return
    kolom.value = r.kolom
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (!pemuat.terkini(saya)) return
    dimuat.value = false
    error.value = isApiError(e) ? e.message : 'Gagal memuat respons.'
  } finally {
    if (pemuat.terkini(saya)) loading.value = false
  }
}

// CR-323 (audit #13): Cari ditunda 300 ms (dulu 1 request per ketikan) + penanda respons basi.
const pemuat = useMuatDaftar({ page, cari, muat: load })

function goTo(n: number): void {
  // CR-323: perubahan halaman dimuat oleh pemantau `useMuatDaftar` (satu request).
  page.value = Math.min(Math.max(1, n), totalPages.value)
}

function simpanBlob(blob: Blob, nama: string): void {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = nama
  a.click()
  URL.revokeObjectURL(url)
}

async function unduhXlsx(): Promise<void> {
  mengunduh.value = true
  error.value = ''
  try {
    simpanBlob(await formDigitalService.unduhXlsx(props.idForm), `respons-form-digital-${props.idForm}.xlsx`)
  } catch (e) {
    error.value = isApiError(e) ? e.message : 'Gagal mengunduh XLSX.'
  } finally {
    mengunduh.value = false
  }
}

async function unduhBerkas(row: BarisRespons, idPertanyaan: string): Promise<void> {
  error.value = ''
  try {
    simpanBlob(await formDigitalService.unduhBerkas(props.idForm, row.id, idPertanyaan), row.jawaban[idPertanyaan] || 'berkas')
  } catch (e) {
    error.value = isApiError(e) ? e.message : 'Gagal mengunduh berkas.'
  }
}

onMounted(() => void load())
</script>

<template>
  <section class="page-fill flex flex-col gap-4" data-testid="form-digital-respons">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <UiButton appearance="ghost" size="sm" variant="secondary" :to="{ name: FORM_DIGITAL_ROUTE.KELOLA }">
          <ArrowLeft class="h-4 w-4" /> Kembali
        </UiButton>
        <h1 class="mt-1 text-xl font-semibold text-slate-900">Respons Form Digital</h1>
        <p class="text-sm text-v5-text-secondary">{{ total }} jawaban masuk.</p>
      </div>
      <UiButton appearance="outline" :loading="mengunduh" data-testid="form-digital-unduh-xlsx" @click="unduhXlsx">
        <Download class="h-4 w-4" /> Unduh XLSX
      </UiButton>
    </div>

    <p v-if="error" class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

    <div class="flex flex-wrap gap-3 rounded-lg border border-slate-200 bg-white p-3">
      <UiSearchInput v-model="cari" placeholder="Cari nama atau NIP" aria-label="Cari nama atau NIP" class="w-64" />
    </div>

    <div class="table-fill overflow-x-auto rounded-lg border border-slate-200 bg-white">
      <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-3">Unit</th>
            <th class="px-4 py-3">Satker</th>
            <th class="px-4 py-3">Nama</th>
            <th class="px-4 py-3">NIP</th>
            <th v-for="k in kolom" :key="k.id" class="px-4 py-3" :data-testid="`form-digital-kolom-${k.id}`">{{ k.label }}</th>
            <th class="px-4 py-3">Waktu Isi (WIB)</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="loading">
            <td :colspan="kolom.length + 5" class="p-0"><UiTableSkeleton :rows="6" :cols="kolom.length + 5" /></td>
          </tr>
          <!-- CR-267: kosong hanya sesudah respons berhasil. -->
          <tr v-else-if="dimuat && items.length === 0">
            <td :colspan="kolom.length + 5" class="px-4 py-8 text-center text-slate-500">Belum ada jawaban.</td>
          </tr>
          <tr v-for="row in items" v-else :key="row.id" :data-testid="`form-digital-respons-${row.id}`">
            <td class="px-4 py-3 text-slate-600">{{ row.unit || '—' }}</td>
            <td class="px-4 py-3 text-slate-600">{{ row.satker || '—' }}</td>
            <td class="px-4 py-3 text-slate-800">{{ row.nama }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ row.nip }}</td>
            <td v-for="k in kolom" :key="k.id" class="whitespace-pre-line px-4 py-3 text-slate-700">
              <button
                v-if="row.berkas.includes(k.id)"
                type="button"
                class="inline-flex items-center gap-1 text-brand-link hover:underline"
                :data-testid="`form-digital-berkas-${row.id}-${k.id}`"
                @click="unduhBerkas(row, k.id)"
              >
                <Paperclip class="h-4 w-4" aria-hidden="true" />{{ row.jawaban[k.id] }}
              </button>
              <template v-else>{{ row.jawaban[k.id] || '—' }}</template>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ row.diisi_at }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
      <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
      <div class="flex gap-1">
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">Sebelumnya</button>
        <button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 disabled:opacity-40" :disabled="page >= totalPages" @click="goTo(page + 1)">Berikutnya</button>
      </div>
    </div>
  </section>
</template>
