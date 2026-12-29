<script setup lang="ts">
/**
 * DIBO untuk semua role (PRD Fase 7 v2.0 §5.6, QASMTASK-109 "View UL_ALL"; Q7-12 tanpa "ask"): daftar dokumen berstatus
 * Aktif (server hanya mengirim status 1), dengan filter jenis dan tahun, pencarian nomor/tentang, paginasi, dan unduh
 * berkas 1–3 lewat permintaan terautentikasi (bukan tautan publik, Q7-14).
 *
 * CR-344 (Figma B-06 `3022:194259/194904/195389`): kartu kaca, kotak cari `UiSearchInput`, tabel header abu muda, tombol berkas
 * `UiButton` berikon, kosong = `UiStateMessage`, galat = `UiNotice`. Teks tetap teks `main`.
 */
import { Download } from 'lucide-vue-next'
import { onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import type { SelectOption } from '@/shared/ui'
import { UiButton, UiCard, UiNotice, UiPagination, UiSearchInput, UiSelect, UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import { diboBacaService } from '../services/konten.service'
import type { DiboBacaRow } from '../types'

const perPage = 10
const items = ref<DiboBacaRow[]>([])
const total = ref(0)
const page = ref(1)
const q = ref('')
const jenis = ref('')
const tahun = ref('')
const opsiJenis = ref<SelectOption[]>([])
/** CR-267: awal = memuat supaya teks kosong tidak tampil sebelum respons pertama. */
const loading = ref(true)
/** CR-267: true hanya sesudah respons daftar berhasil; teks kosong tidak tampil sebelum muat/sesudah galat. */
const dimuat = ref(false)
const error = ref('')
const mengunduh = ref('')

const tahunIni = new Date().getFullYear()
const opsiTahun: SelectOption[] = Array.from({ length: 15 }, (_, i) => ({ value: String(tahunIni - i), label: String(tahunIni - i) }))

/** CR-363: hanya permintaan terbaru yang boleh menulis hasil, galat, dan tanda memuat. */
let token = 0

async function load(): Promise<void> {
  const saya = ++token
  loading.value = true
  error.value = ''
  try {
    const r = await diboBacaService.list({
      page: page.value,
      per_page: perPage,
      q: q.value.trim() || undefined,
      jenis: jenis.value || undefined,
      tahun: tahun.value || undefined,
    })
    if (saya !== token) return
    items.value = r.items
    total.value = r.total
    dimuat.value = true
  } catch (e) {
    if (saya !== token) return
    dimuat.value = false
    error.value = isApiError(e) ? e.message : 'Gagal memuat kamus kepegawaian.'
  } finally {
    if (saya === token) loading.value = false
  }
}

function dariFilter(): void {
  if (page.value === 1) void load()
  else page.value = 1
}

let timer: ReturnType<typeof setTimeout> | undefined
watch(q, () => {
  clearTimeout(timer)
  timer = setTimeout(dariFilter, 300)
})
watch([jenis, tahun], dariFilter)
watch(page, () => void load())

async function unduh(row: DiboBacaRow, no: number): Promise<void> {
  mengunduh.value = `${row.id}-${no}`
  error.value = ''
  try {
    await diboBacaService.unduh(row.id, no, `dibo-${row.id}-${no}`)
  } catch (e) {
    error.value = isApiError(e) ? e.message : 'Gagal mengunduh berkas.'
  } finally {
    mengunduh.value = ''
  }
}

onMounted(async () => {
  void load()
  try {
    opsiJenis.value = (await diboBacaService.jenis()).map((j) => ({ value: j.id, label: j.nama }))
  } catch {
    // filter jenis opsional
  }
})
</script>

<template>
  <section class="flex flex-col gap-4" data-testid="konten-dibo-baca">
    <UiCard glass flush>
      <template #header>
        <h1 class="text-h5 font-semibold text-v5-text">Kamus Kepegawaian</h1>
      </template>
      <div class="flex flex-col gap-4 border-t border-slate-200/70 px-5 pb-5 pt-4">
        <p class="text-body2 text-v5-text-secondary">Dokumen dan peraturan kepegawaian yang dibagikan untuk Anda.</p>

        <div class="flex flex-wrap items-end gap-3">
          <UiSearchInput v-model="q" class="min-w-[12.5rem] flex-1" placeholder="Cari nomor atau tentang" label="Cari nomor atau tentang" data-testid="dibo-cari" />
          <UiSelect v-model="jenis" :options="opsiJenis" clearable size="sm" placeholder="Semua jenis" aria-label="Filter jenis" class="w-52" />
          <UiSelect v-model="tahun" :options="opsiTahun" clearable size="sm" placeholder="Semua tahun" aria-label="Filter tahun" class="w-40" />
        </div>

        <UiNotice v-if="error" tone="danger">
          {{ error }}
          <UiButton v-if="!dimuat" variant="secondary" size="sm" class="mt-2" :loading="loading" data-testid="dibo-coba-lagi" @click="load">Coba Lagi</UiButton>
        </UiNotice>

        <div class="scrollbar-slim overflow-x-auto">
          <table class="tabel-hp min-w-full text-body2">
            <thead class="bg-slate-100/80 text-left text-caption font-medium text-v5-text-muted">
              <tr>
                <th class="px-4 py-3">Nomor</th>
                <th class="px-4 py-3">Tahun</th>
                <th class="px-4 py-3">Tentang</th>
                <th class="px-4 py-3">Jenis</th>
                <th class="px-4 py-3">Berkas</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200/70">
              <tr v-if="loading">
                <td colspan="5" class="p-0"><UiTableSkeleton :rows="6" :cols="5" /></td>
              </tr>
              <tr v-else-if="dimuat && items.length === 0">
                <td colspan="5" class="p-0" data-testid="dibo-kosong">
                  <UiStateMessage type="no-result" compact title="Belum ada kamus kepegawaian yang cocok." />
                </td>
              </tr>
              <tr v-for="row in items" v-else :key="row.id" class="hover:bg-white/60" :data-testid="`dibo-row-${row.id}`">
                <td class="whitespace-nowrap px-4 py-3 font-medium text-v5-text">{{ row.nomor || '—' }}</td>
                <td class="px-4 py-3 text-v5-text-secondary" data-label="Tahun">{{ row.tahun || '—' }}</td>
                <td class="px-4 py-3 text-v5-text">
                  {{ row.tentang }}
                  <span v-if="row.keterangan" class="mt-0.5 block text-caption text-v5-text-muted">{{ row.keterangan }}</span>
                </td>
                <td class="px-4 py-3 text-v5-text-secondary" data-label="Jenis">{{ row.jenis || '—' }}</td>
                <td class="px-4 py-3">
                  <div class="flex flex-wrap gap-2">
                    <UiButton
                      v-for="no in row.berkas"
                      :key="no"
                      variant="primary"
                      appearance="outline"
                      size="sm"
                      :disabled="mengunduh === `${row.id}-${no}`"
                      :aria-label="`Unduh berkas ${no} kamus kepegawaian ${row.nomor}`"
                      :data-testid="`dibo-unduh-${row.id}-${no}`"
                      @click="unduh(row, no)"
                    >
                      <template #icon-left><Download class="h-3.5 w-3.5" aria-hidden="true" /></template>
                      Berkas {{ no }}
                    </UiButton>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <UiPagination v-if="total > perPage" v-model:page="page" :per-page="perPage" :total="total" />
      </div>
    </UiCard>
  </section>
</template>
