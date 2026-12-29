<script setup lang="ts">
/**
 * Rekap respons form digital (F-06, MAKE-083, role 1): tabel berhalaman dengan kolom dinamis dari SKEMA form (bukan dari
 * jawaban pertama), unit/satker, waktu isi (WIB), unduh XLSX (semua baris, audit di server) dan unduh berkas jawaban.
 * Isi jawaban dirender sebagai teks (menutup XSS legacy). Rekap baca-saja: tanpa kolom Aksi ⋮.
 */
import { ArrowLeft, Download, Paperclip } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiCard, UiSearchInput, UiStateMessage, UiTableSkeleton } from '@/shared/ui'
import { useMuatDaftar } from '@/shared/composables/useMuatDaftar'
import { formatTanggalIndonesia, formatWaktuIndonesia } from '@/shared/utils/dateTime'

import { FORM_DIGITAL_ROUTE } from '../routes'
import { formDigitalService } from '../services/formDigital.service'
import type { BarisRespons, KolomRespons } from '../types'

const props = defineProps<{ idForm: number }>()

const kolom = ref<KolomRespons[]>([])
const items = ref<BarisRespons[]>([])
const total = ref(0)
/** CR-390: judul form yang responsnya dibuka. */
const judulForm = ref('')
const page = ref(1)
const perPage = 20
const cari = ref('')
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const mengunduh = ref(false)
/** Galat muat daftar (mengganti tabel + Coba lagi). */
const error = ref('')
/** Galat aksi unduh (banner; tabel tetap tampil). */
const errorAksi = ref('')
const TH = 'whitespace-nowrap px-6 py-2.5 text-[0.75rem] font-semibold leading-4 tracking-[0.1px] text-v5-text-muted'

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))

async function load(): Promise<void> {
  const saya = pemuat.mulai()
  loading.value = true
  error.value = ''
  try {
    const r = await formDigitalService.respons(props.idForm, { page: page.value, per_page: perPage, q: pemuat.cariBerlaku.value || undefined })
    if (!pemuat.terkini(saya)) return
    kolom.value = r.kolom
    judulForm.value = r.judul_form ?? ''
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
  errorAksi.value = ''
  try {
    simpanBlob(await formDigitalService.unduhXlsx(props.idForm), `respons-form-digital-${props.idForm}.xlsx`)
  } catch (e) {
    errorAksi.value = isApiError(e) ? e.message : 'Gagal mengunduh XLSX.'
  } finally {
    mengunduh.value = false
  }
}

async function unduhBerkas(row: BarisRespons, idPertanyaan: string): Promise<void> {
  errorAksi.value = ''
  try {
    simpanBlob(await formDigitalService.unduhBerkas(props.idForm, row.id, idPertanyaan), row.jawaban[idPertanyaan] || 'berkas')
  } catch (e) {
    errorAksi.value = isApiError(e) ? e.message : 'Gagal mengunduh berkas.'
  }
}

onMounted(() => void load())
</script>

<template>
  <section class="page-fill flex flex-col" data-testid="form-digital-respons">
    <UiCard glass fill flush>
      <template #header>
        <div class="flex items-center gap-3">
          <UiButton variant="secondary" :to="{ name: FORM_DIGITAL_ROUTE.KELOLA }" data-testid="form-digital-kembali"><ArrowLeft class="h-4 w-4" aria-hidden="true" /> Kembali</UiButton>
          <h1 class="text-[1.0625rem] font-semibold leading-[1.625rem] tracking-[-0.25px] text-v5-text">Respons Form Digital</h1>
        </div>
      </template>
      <template #actions>
        <UiButton variant="secondary" :loading="mengunduh" data-testid="form-digital-unduh-xlsx" @click="unduhXlsx"><Download class="h-4 w-4" aria-hidden="true" /> Unduh XLSX</UiButton>
      </template>

      <p class="px-5 pt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary"><span v-if="judulForm" class="font-medium text-v5-text" data-testid="form-digital-respons-judul">{{ judulForm }}</span><template v-if="judulForm"> · </template>{{ total }} jawaban masuk.</p>

      <div class="px-5 pb-4 pt-3">
        <UiSearchInput v-model="cari" placeholder="Cari nama atau NIP" aria-label="Cari nama atau NIP" label="Cari nama atau NIP" />
      </div>

      <p v-if="errorAksi" class="mx-5 mb-3 rounded-v5-md bg-danger-soft px-3 py-2 text-[0.8125rem] text-danger-strong" role="alert">{{ errorAksi }}</p>

      <div v-if="loading" class="table-fill" data-testid="form-digital-respons-loading">
        <UiTableSkeleton :rows="6" :cols="kolom.length + 5" label="Memuat respons form digital" />
      </div>
      <div v-else-if="error" class="table-fill" data-testid="form-digital-respons-error">
        <UiStateMessage type="error" :description="error">
          <template #actions>
            <UiButton variant="secondary" data-testid="form-digital-respons-retry" @click="load">Coba lagi</UiButton>
          </template>
        </UiStateMessage>
      </div>
      <!-- CR-267: kosong hanya sesudah respons berhasil. -->
      <div v-else-if="dimuat && items.length === 0" class="table-fill" data-testid="form-digital-respons-empty">
        <UiStateMessage :type="cari.trim() !== '' ? 'no-result' : 'no-data'" description="Belum ada jawaban." />
      </div>
      <div v-else class="table-fill overflow-x-auto">
        <table class="min-w-full text-[0.8125rem] leading-5">
          <thead class="text-left">
            <tr class="bg-[rgb(29_29_31/0.05)]">
              <th :class="TH">Unit</th>
              <th :class="TH">Satker</th>
              <th :class="TH">Nama</th>
              <th :class="TH">NIP</th>
              <th v-for="k in kolom" :key="k.id" :class="TH" :data-testid="`form-digital-kolom-${k.id}`">{{ k.label }}</th>
              <th :class="TH">Waktu Isi (WIB)</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-v5-border-subtle">
            <tr v-for="row in items" :key="row.id" class="hover:bg-slate-50" :data-testid="`form-digital-respons-${row.id}`">
              <td class="px-6 py-3 text-v5-text-secondary">{{ row.unit || '—' }}</td>
              <td class="px-6 py-3 text-v5-text-secondary">{{ row.satker || '—' }}</td>
              <td class="px-6 py-3 text-v5-text">{{ row.nama }}</td>
              <td class="whitespace-nowrap px-6 py-3 text-v5-text-secondary">{{ row.nip }}</td>
              <td v-for="k in kolom" :key="k.id" class="whitespace-pre-line px-6 py-3 text-v5-text-secondary">
                <button
                  v-if="row.berkas.includes(k.id)"
                  type="button"
                  class="inline-flex items-center gap-1 rounded-v5-sm text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
                  :data-testid="`form-digital-berkas-${row.id}-${k.id}`"
                  @click="unduhBerkas(row, k.id)"
                >
                  <Paperclip class="h-4 w-4" aria-hidden="true" />{{ row.jawaban[k.id] }}
                </button>
                <template v-else>{{ (k.tipe === 'tanggal' ? formatTanggalIndonesia(row.jawaban[k.id]) : row.jawaban[k.id]) || '—' }}</template>
              </td>
              <td class="whitespace-nowrap px-6 py-3 text-v5-text-secondary">{{ formatWaktuIndonesia(row.diisi_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div
        v-if="!error && (total > 0 || (loading && dimuat))"
        class="flex flex-wrap items-center justify-between gap-2 border-t border-v5-border-subtle px-6 py-3 text-[0.8125rem] leading-5 text-v5-text-muted"
        data-testid="form-digital-respons-pagination"
      >
        <span>{{ total }} data · halaman {{ page }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <UiButton variant="secondary" :disabled="page <= 1 || loading" @click="goTo(page - 1)">Sebelumnya</UiButton>
          <UiButton variant="secondary" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">Berikutnya</UiButton>
        </div>
      </div>
    </UiCard>
  </section>
</template>
