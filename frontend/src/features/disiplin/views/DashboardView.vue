<script setup lang="ts">
/**
 * Dashboard Disiplin (PRD §6.2, §7.10; K-51, K-52; prototipe v31 `vDashboard()` / `vDashPeg()`; tanpa frame Figma, PN-D7).
 * `GET disiplin/dashboard` menentukan bentuknya: PIC → `operasional` (angka asli, saringan Periode registrasi + Unit Eselon I,
 * tombol "Unduh laporan"); pegawai dan Biro Keuangan → `anonim` (saringan Periode saja, angka 0–4 = "<5" dari server).
 * AC-D10.5: G/K tidak melihat saringan unit, tombol unduh, maupun kartu operasional. AC-D10.3: batang memakai teks angka yang
 * sama dengan yang ditampilkan. AC-D10.7: label pola panjang lewat tooltip + aria-label (UiBarHorizontal), tanpa `title`.
 * Halaman grafik/ringkasan → menggulir normal (bukan `page-fill`, AGENTS.md §3.4).
 */
import { Download } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBarHorizontal, UiButton, UiCard, UiContentSkeleton, UiNotice, UiSelect, UiStatTile, type BarHorizontal } from '@/shared/ui'

import { CATATAN_ANONIM, DESKRIPSI_DASHBOARD_ANONIM, DESKRIPSI_DASHBOARD_PIC } from '../constants'
import { formatBulan } from '../kasus'
import { opsiPeriode, pendekkan } from '../laporan'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import { punyaPeran } from '../stores/disiplin'
import type { DashboardAnonim, DashboardDisiplin, DashboardOperasional } from '../types'

const tahun = new Date().getFullYear()
const data = ref<DashboardDisiplin | null>(null)
const memuat = ref(true)
const galat = ref('')
/** Kosong = bawaan server (P `semua`, G/K tahun berjalan). */
const periode = ref('')
const unit = ref('')
let urutan = 0

const pic = computed(() => punyaPeran('pic'))
const op = computed<DashboardOperasional | null>(() => (data.value?.jenis === 'operasional' ? data.value : null))
const anonim = computed<DashboardAnonim | null>(() => (data.value?.jenis === 'anonim' ? data.value : null))

const opsiPeriodeTampil = computed(() => opsiPeriode(tahun, op.value !== null || (data.value === null && pic.value)))
const nilaiPeriode = computed(() => periode.value || data.value?.periode.kode || '')
const opsiUnit = computed(() => [{ value: '', label: 'Semua unit' }, ...(op.value?.pilihan_unit ?? []).map((u) => ({ value: String(u.id), label: u.nama }))])

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.dashboard(periode.value || undefined, op.value && unit.value ? Number(unit.value) : null)
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Dashboard gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function pilihPeriode(v: string | number | null): void {
  periode.value = String(v ?? '')
  void muat()
}

function pilihUnit(v: string | number | null): void {
  unit.value = String(v ?? '')
  void muat()
}

const barTahap = computed<BarHorizontal[]>(() => (op.value?.per_tahap ?? []).map((t) => ({ key: String(t.tahap), label: `${t.tahap} ${t.label}`, value: t.jumlah })))

const barKeputusan = computed<BarHorizontal[]>(() => {
  const j = op.value?.jenis_keputusan
  if (!j) return []
  const baris: BarHorizontal[] = [
    { key: 'ringan', label: 'Ringan', value: j.ringan },
    { key: 'sedang', label: 'Sedang', value: j.sedang },
    { key: 'berat', label: 'Berat', value: j.berat },
    { key: 'tidak_terbukti', label: 'Tidak terbukti', value: j.tidak_terbukti },
  ]
  // Sanksi moral (jalur Kode Etik, K-3) hanya tampil bila ada; selama jalur itu ditunda nilainya 0.
  if (j.sanksi_moral > 0) baris.splice(3, 0, { key: 'sanksi_moral', label: 'Sanksi moral', value: j.sanksi_moral })
  return baris
})

const persenTepat = computed(() => op.value?.ketepatan_waktu.persen ?? null)
const barTepat = computed<BarHorizontal[]>(() => [{ key: 'tepat', label: 'Tahap tepat waktu', value: persenTepat.value ?? 0, teks: persenTepat.value === null ? '—' : `${persenTepat.value}%` }])

const barPola = computed<BarHorizontal[]>(() =>
  (op.value?.pola ?? []).map((p) => {
    const lengkap = p.kode === 0 ? p.label : `${p.kode} · ${p.label}`
    const pendek = pendekkan(lengkap)
    return { key: String(p.kode), label: pendek, value: p.jumlah, keterangan: pendek === lengkap ? undefined : lengkap }
  }),
)

const barisUpaya = computed(() => {
  const u = op.value?.upaya_administratif
  if (!u) return []
  return [
    { key: 'diajukan', label: 'Diajukan', nilai: u.diajukan },
    { key: 'menguatkan', label: 'Putusan menguatkan', nilai: u.menguatkan },
    { key: 'mengubah', label: 'Putusan mengubah', nilai: u.mengubah },
    { key: 'membatalkan', label: 'Putusan membatalkan', nilai: u.membatalkan },
    { key: 'tidak_dapat_diterima', label: 'Tidak dapat diterima', nilai: u.tidak_dapat_diterima },
    { key: 'belum_diputus', label: 'Belum diputus', nilai: u.belum_diputus },
  ]
})

const barisKepatuhan = computed(() => {
  const k = op.value?.kepatuhan_eksekusi
  if (!k) return []
  return [
    { key: 'sdm', label: 'Eksekusi SDM selesai', nilai: `${k.sdm_selesai} / ${k.sdm_total}` },
    { key: 'blokir', label: 'Pemblokiran aktif', nilai: String(k.blokir_aktif) },
    { key: 'potongan', label: 'Tindak lanjut keuangan dimulai tepat periode', nilai: `${k.potongan_tepat} / ${k.potongan_total}` },
    { key: 'koreksi', label: 'Koreksi/pemulihan', nilai: String(k.koreksi_pemulihan) },
  ]
})

const barisTingkat = computed(() => {
  const t = anonim.value?.keputusan_per_tingkat
  if (!t) return []
  return [
    { key: 'ringan', label: 'Ringan', nilai: t.ringan },
    { key: 'sedang', label: 'Sedang', nilai: t.sedang },
    { key: 'berat', label: 'Berat', nilai: t.berat },
    { key: 'tidak_terbukti', label: 'Tidak terbukti', nilai: t.tidak_terbukti },
  ]
})

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-dashboard">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-3xl">
          <h1 class="text-xl font-semibold text-slate-900">Dashboard Disiplin</h1>
          <p class="text-sm text-v5-text-secondary">{{ op || (!data && pic) ? DESKRIPSI_DASHBOARD_PIC : DESKRIPSI_DASHBOARD_ANONIM }}</p>
        </div>
        <UiButton v-if="op" :to="{ name: 'disiplin-laporan' }" data-testid="disiplin-dashboard-unduh">
          <Download class="size-4" aria-hidden="true" /> Unduh laporan
        </UiButton>
      </div>

      <UiCard>
        <div class="grid gap-4 sm:grid-cols-3">
          <UiSelect
            :model-value="nilaiPeriode"
            :options="opsiPeriodeTampil"
            :label="op ? 'Periode registrasi' : 'Periode'"
            :disabled="memuat && !data"
            data-testid="disiplin-dashboard-periode"
            @update:model-value="pilihPeriode"
          />
          <template v-if="op">
            <UiSelect
              :model-value="unit"
              :options="opsiUnit"
              label="Unit Eselon I terlapor"
              searchable
              data-testid="disiplin-dashboard-unit"
              @update:model-value="pilihUnit"
            />
            <div class="flex flex-col justify-end">
              <span class="text-[0.8125rem] text-v5-text">Cakupan</span>
              <span class="text-base font-semibold text-slate-900" data-testid="disiplin-dashboard-cakupan">{{ op.cakupan }} kasus</span>
            </div>
          </template>
        </div>
      </UiCard>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-dashboard-galat">{{ galat }}</UiNotice>
      <UiContentSkeleton v-if="memuat && !data" />

      <!-- PIC: dashboard operasional (angka asli) -->
      <template v-if="op">
        <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5" data-testid="disiplin-dashboard-kpi">
          <UiStatTile label="Teregistrasi" :value="op.kpi.teregistrasi" tone="primary" outlined data-testid="disiplin-dashboard-kpi-teregistrasi" />
          <UiStatTile label="Sedang berjalan" :value="op.kpi.berjalan" tone="info" outlined data-testid="disiplin-dashboard-kpi-berjalan" />
          <UiStatTile label="Selesai" :value="op.kpi.selesai" tone="success" outlined data-testid="disiplin-dashboard-kpi-selesai" />
          <UiStatTile label="Tidak dilanjutkan" :value="op.kpi.tidak_dilanjutkan" tone="violet" outlined data-testid="disiplin-dashboard-kpi-tidak" />
          <UiStatTile label="Lewat tenggat" :value="op.kpi.lewat_tenggat" tone="danger" outlined data-testid="disiplin-dashboard-kpi-lewat" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
          <UiCard title="Kasus berjalan per tahap" data-testid="disiplin-dashboard-tahap">
            <UiBarHorizontal :items="barTahap" caption="Kasus berjalan per tahap" lebar-label="sm:w-60" testid="disiplin-bar-tahap" />
          </UiCard>
          <div class="flex flex-col gap-4">
            <UiCard :title="`Jenis keputusan (${op.jenis_keputusan.total})`" data-testid="disiplin-dashboard-keputusan">
              <UiBarHorizontal :items="barKeputusan" :max="Math.max(1, op.jenis_keputusan.total)" caption="Jenis keputusan" lebar-label="sm:w-28" testid="disiplin-bar-keputusan" />
            </UiCard>
            <UiCard title="Ketepatan waktu" data-testid="disiplin-dashboard-ketepatan">
              <UiBarHorizontal :items="barTepat" :max="100" :tone="persenTepat !== null && persenTepat >= 90 ? 'success' : 'warning'" caption="Ketepatan waktu" lebar-label="sm:w-36" testid="disiplin-bar-tepat" />
              <div class="mt-3 flex items-center justify-between text-sm">
                <span class="text-slate-700">Median registrasi → keputusan</span>
                <b class="text-slate-900" data-testid="disiplin-dashboard-median">{{ op.ketepatan_waktu.median_hari_kerja === null ? '—' : `${op.ketepatan_waktu.median_hari_kerja} HK` }}</b>
              </div>
              <p class="mt-1 text-xs text-slate-500">Dari {{ op.ketepatan_waktu.tahap_selesai }} tahap selesai; batas mengikuti parameter P02 dan P08.</p>
            </UiCard>
          </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
          <UiCard title="Kasus per pola perbuatan" data-testid="disiplin-dashboard-pola">
            <p class="mb-3 text-xs text-slate-500">
              Pola utama hasil pemeriksaan, atau perkiraan pola di Tahap 2 bila belum diperiksa (SK Sesmen 116/2026 Tabel 1).
            </p>
            <UiBarHorizontal :items="barPola" caption="Kasus per pola perbuatan" lebar-label="sm:w-64" testid="disiplin-bar-pola" />
            <div v-if="op.pola_lainnya_uraian.length" class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-700" data-testid="disiplin-dashboard-uraian">
              <b class="text-slate-900">Uraian di luar Tabel 1:</b>
              <ul class="mt-1 list-disc pl-5">
                <li v-for="(u, i) in op.pola_lainnya_uraian" :key="i">{{ u }}</li>
              </ul>
            </div>
          </UiCard>
          <div class="flex flex-col gap-4">
            <UiCard title="Tren bulanan" flush data-testid="disiplin-dashboard-tren">
              <div class="scrollbar-slim overflow-x-auto">
                <table class="min-w-full text-sm">
                  <caption class="sr-only">Tren 6 bulan: kasus masuk dan keputusan ditetapkan</caption>
                  <thead class="bg-slate-50">
                    <tr>
                      <th scope="col" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Bulan</th>
                      <th scope="col" class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Kasus masuk</th>
                      <th scope="col" class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Keputusan ditetapkan</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr v-for="t in op.tren" :key="t.bulan" :data-testid="`disiplin-tren-${t.bulan}`">
                      <th scope="row" class="px-4 py-2 text-left font-normal text-slate-700">{{ formatBulan(t.bulan) }}</th>
                      <td class="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{{ t.masuk }}</td>
                      <td class="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{{ t.diputus }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </UiCard>
            <UiCard title="Keberatan dan banding administratif" data-testid="disiplin-dashboard-upaya">
              <dl class="divide-y divide-slate-100 text-sm">
                <div v-for="b in barisUpaya" :key="b.key" class="flex items-center justify-between py-2" :data-testid="`disiplin-upaya-${b.key}`">
                  <dt class="text-slate-700">{{ b.label }}</dt>
                  <dd class="font-semibold tabular-nums text-slate-900">{{ b.nilai }}</dd>
                </div>
              </dl>
            </UiCard>
          </div>
        </div>

        <UiCard title="Kepatuhan eksekusi" data-testid="disiplin-dashboard-kepatuhan">
          <dl class="grid gap-x-8 text-sm sm:grid-cols-2">
            <div v-for="b in barisKepatuhan" :key="b.key" class="flex items-center justify-between border-b border-slate-100 py-2" :data-testid="`disiplin-kepatuhan-${b.key}`">
              <dt class="text-slate-700">{{ b.label }}</dt>
              <dd class="font-semibold tabular-nums text-slate-900">{{ b.nilai }}</dd>
            </div>
          </dl>
        </UiCard>
      </template>

      <!-- Pegawai & Biro Keuangan: versi anonim (AC-D09.1, AC-D10.5) -->
      <template v-else-if="anonim">
        <div class="grid gap-3 sm:grid-cols-3" data-testid="disiplin-dashboard-kpi">
          <UiStatTile label="Kasus teregistrasi" :value="anonim.teregistrasi" tone="primary" outlined data-testid="disiplin-dashboard-anonim-teregistrasi" />
          <UiStatTile label="Kasus selesai" :value="anonim.selesai" tone="success" outlined data-testid="disiplin-dashboard-anonim-selesai" />
          <UiStatTile label="Keputusan ditetapkan" :value="anonim.keputusan_ditetapkan" tone="violet" outlined data-testid="disiplin-dashboard-anonim-keputusan" />
        </div>
        <UiCard title="Keputusan menurut tingkat" data-testid="disiplin-dashboard-tingkat">
          <dl class="divide-y divide-slate-100 text-sm">
            <div v-for="b in barisTingkat" :key="b.key" class="flex items-center justify-between py-2" :data-testid="`disiplin-tingkat-${b.key}`">
              <dt class="text-slate-700">{{ b.label }}</dt>
              <dd class="font-semibold tabular-nums text-slate-900">{{ b.nilai }}</dd>
            </div>
          </dl>
        </UiCard>
        <p class="text-xs text-slate-500" data-testid="disiplin-dashboard-catatan-anonim">{{ CATATAN_ANONIM }} Periode: {{ anonim.periode.label }}.</p>
      </template>
    </section>
  </RedesignShell>
</template>
