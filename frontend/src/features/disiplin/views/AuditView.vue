<script setup lang="ts">
/**
 * Jejak Audit modul Disiplin — Super Admin (PRD §6.2, §7.10; FD-33; prototipe v31 `vAudit()`; tanpa frame Figma, PN-D7).
 * `GET audit` (hanya entitas `dis_*`, terbaru dulu; identitas pelapor disamarkan server). Kotak cari (`q`, min. 2 huruf) di
 * baris filter; saringan lain (tanggal dari/sampai, jenis entitas, nomor kasus) lewat panel `UiDrawer` + chip aktif `UiChip`.
 * Catatan hanya-baca (tanpa kolom Aksi). Halaman tabel → `page-fill` + `table-fill`.
 */
import { SlidersHorizontal } from 'lucide-vue-next'
import { computed, onMounted, reactive, ref, watch } from 'vue'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiChip, UiDrawer, UiNotice, UiPagination, UiSearchInput, UiSelect, UiTableSkeleton, UiTextField } from '@/shared/ui'

import { formatTanggal, formatWaktu } from '../kasus'
import { labelEvent, ringkasPerubahan } from '../laporan'
import { disiplinService, galatKolom, pesanGalat } from '../services/disiplin.service'
import type { FilterAudit, HalamanAudit } from '../types'

const PER_HALAMAN = 20
const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'

interface Saringan {
  dari: string
  sampai: string
  jenis: string
  kasus: string
}

const kosong = (): Saringan => ({ dari: '', sampai: '', jenis: '', kasus: '' })
const saringan = reactive<Saringan>(kosong())
const draf = reactive<Saringan>(kosong())
const q = ref('')
const data = ref<HalamanAudit | null>(null)
const pilihanJenis = ref<{ kode: string; label: string }[]>([])
const memuat = ref(true)
const galat = ref('')
const galatSaringan = ref<Record<string, string>>({})
const halaman = ref(1)
const panel = ref(false)
let urutan = 0

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  const filter: FilterAudit = { ...saringan, q: q.value.trim().length >= 2 ? q.value : '', page: halaman.value, per_page: PER_HALAMAN }
  try {
    const hasil = await disiplinService.audit(filter)
    if (ke !== urutan) return
    data.value = hasil
    if (hasil.pilihan_jenis.length) pilihanJenis.value = hasil.pilihan_jenis
    galatSaringan.value = {}
  } catch (err) {
    if (ke !== urutan) return
    galatSaringan.value = galatKolom(err)
    galat.value = pesanGalat(err, 'Jejak audit gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

let jeda: ReturnType<typeof setTimeout> | undefined
watch(q, () => {
  clearTimeout(jeda)
  jeda = setTimeout(() => {
    halaman.value = 1
    void muat()
  }, 300)
})

function bukaPanel(): void {
  Object.assign(draf, saringan)
  panel.value = true
}

function terapkan(): void {
  Object.assign(saringan, draf)
  halaman.value = 1
  panel.value = false
  void muat()
}

function resetDraf(): void {
  Object.assign(draf, kosong())
}

const opsiJenis = computed(() => [{ value: '', label: 'Semua jenis' }, ...pilihanJenis.value.map((j) => ({ value: j.kode, label: j.label }))])
const labelJenis = (kode: string): string => pilihanJenis.value.find((j) => j.kode === kode)?.label ?? kode

const chips = computed(() => {
  const c: { kunci: keyof Saringan; teks: string }[] = []
  if (saringan.dari) c.push({ kunci: 'dari', teks: `Dari ${formatTanggal(saringan.dari)}` })
  if (saringan.sampai) c.push({ kunci: 'sampai', teks: `Sampai ${formatTanggal(saringan.sampai)}` })
  if (saringan.jenis) c.push({ kunci: 'jenis', teks: `Jenis: ${labelJenis(saringan.jenis)}` })
  if (saringan.kasus) c.push({ kunci: 'kasus', teks: `Kasus ${saringan.kasus}` })
  return c
})

function hapusChip(kunci: keyof Saringan): void {
  saringan[kunci] = ''
  halaman.value = 1
  void muat()
}

function resetSemua(): void {
  Object.assign(saringan, kosong())
  halaman.value = 1
  void muat()
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="page-fill flex flex-col gap-4" data-testid="disiplin-audit">
      <div class="max-w-3xl">
        <h1 class="text-xl font-semibold text-slate-900">Jejak Audit</h1>
        <p class="text-sm text-v5-text-secondary">Catatan seluruh aktivitas modul Disiplin Terintegrasi; tidak dapat diubah atau dihapus.</p>
      </div>

      <UiCard flush fill>
        <div class="flex flex-wrap items-end gap-3 px-5 pt-5">
          <div class="min-w-64 flex-1">
            <UiSearchInput v-model="q" label="Cari aktivitas, pengguna, atau isi perubahan" placeholder="Cari (min. 2 huruf)" data-testid="disiplin-audit-cari" />
          </div>
          <UiButton variant="secondary" appearance="outline" data-testid="disiplin-audit-filter" @click="bukaPanel">
            <SlidersHorizontal class="size-4" aria-hidden="true" /> Filter
          </UiButton>
        </div>
        <ul v-if="chips.length" class="flex flex-wrap items-center gap-2 px-5 pt-3" aria-label="Filter aktif" data-testid="disiplin-audit-chips">
          <li v-for="c in chips" :key="c.kunci">
            <UiChip :label="c.teks" :remove-label="`Hapus filter ${c.teks}`" :testid="`disiplin-audit-chip-${c.kunci}`" @remove="hapusChip(c.kunci)" />
          </li>
          <li>
            <button
              type="button"
              class="rounded-v5-sm px-1 text-[0.8125rem] font-medium text-brand-link hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
              data-testid="disiplin-audit-reset"
              @click="resetSemua"
            >
              Reset
            </button>
          </li>
        </ul>
        <div class="px-5 pt-3">
          <UiNotice v-if="galat" tone="danger" data-testid="disiplin-audit-galat">{{ galat }}</UiNotice>
        </div>
        <div class="table-fill scrollbar-slim mt-3 overflow-x-auto" data-testid="disiplin-audit-tabel">
          <table class="min-w-full text-sm">
            <thead class="bg-slate-50">
              <tr>
                <th scope="col" :class="TH">Waktu</th>
                <th scope="col" :class="TH">Pengguna</th>
                <th scope="col" :class="TH">Aktivitas</th>
                <th scope="col" :class="TH">Data</th>
                <th scope="col" :class="TH">Perubahan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="memuat">
                <td colspan="5" class="p-0"><UiTableSkeleton :rows="6" :cols="5" label="Memuat jejak audit" /></td>
              </tr>
              <tr v-else-if="(data?.items.length ?? 0) === 0">
                <td colspan="5" class="p-0" data-testid="disiplin-audit-kosong"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Belum ada aktivitas yang cocok.</div></td>
              </tr>
              <template v-else>
                <tr v-for="row in data?.items ?? []" :key="row.id" :data-testid="`disiplin-audit-baris-${row.id}`">
                  <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ formatWaktu(row.waktu) }}</td>
                  <td class="px-4 py-3">
                    <p class="text-slate-800">{{ row.pengguna?.nama || 'Sistem' }}</p>
                    <p v-if="row.pengguna?.nip" class="font-mono text-xs text-slate-500">{{ row.pengguna.nip }}</p>
                  </td>
                  <td class="px-4 py-3 text-slate-700">{{ labelEvent(row.event) }} {{ labelJenis(row.entitas).toLowerCase() }}</td>
                  <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-500">{{ row.entitas }}{{ row.entitas_id ? ` #${row.entitas_id}` : '' }}</td>
                  <td class="min-w-72 px-4 py-3 text-xs text-slate-600">
                    <ul>
                      <li v-for="(r, i) in ringkasPerubahan(row)" :key="i" class="break-words">{{ r }}</li>
                    </ul>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div v-if="data && data.total > PER_HALAMAN" class="px-5 pb-4 pt-3">
          <UiPagination :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
        </div>
      </UiCard>

      <UiDrawer v-model:open="panel" title="Filter jejak audit" size="sm" testid="disiplin-audit-panel">
        <div class="flex flex-col gap-4">
          <UiTextField v-model="draf.dari" type="date" label="Dari tanggal" :help-text="galatSaringan.dari" :state="galatSaringan.dari ? 'error' : 'default'" data-testid="disiplin-audit-dari" />
          <UiTextField v-model="draf.sampai" type="date" label="Sampai tanggal" :help-text="galatSaringan.sampai" :state="galatSaringan.sampai ? 'error' : 'default'" data-testid="disiplin-audit-sampai" />
          <UiSelect v-model="draf.jenis" :options="opsiJenis" label="Jenis data" searchable data-testid="disiplin-audit-jenis" />
          <UiTextField
            v-model="draf.kasus"
            label="Nomor kasus"
            placeholder="DT-2026-0001"
            :help-text="galatSaringan.kasus || 'Format DT-YYYY-NNNN.'"
            :state="galatSaringan.kasus ? 'error' : 'default'"
            data-testid="disiplin-audit-kasus"
          />
        </div>
        <template #footer>
          <UiButton variant="secondary" data-testid="disiplin-audit-reset-draf" @click="resetDraf">Reset</UiButton>
          <UiButton data-testid="disiplin-audit-terapkan" @click="terapkan">Terapkan</UiButton>
        </template>
      </UiDrawer>
    </section>
  </RedesignShell>
</template>
