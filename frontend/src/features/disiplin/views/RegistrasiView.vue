<script setup lang="ts">
/**
 * Registrasi Temuan — Tahap 1 (PRD §7.3–7.4, prototipe v28 `vRegistrasi`; tanpa frame Figma, PN-D7). `POST disiplin/kasus`
 * → 201 detail, lalu pindah ke Detail Kasus untuk mengunggah D1.2/D1.3.
 * [I] Belum ada endpoint pencarian pegawai untuk petugas (role 2): terlapor & pelapor pegawai diisi lewat NIP; backend
 * memvalidasi (pegawai aktif PNS/PPPK, pelapor ≠ terlapor).
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import { UiButton, UiCard, UiNotice, UiRadioGroup, UiSelect, UiTextarea, UiTextField, useToast } from '@/shared/ui'

import { OPSI_PELAPOR } from '../constants'
import { hariIniLokal } from '../kasus'
import { disiplinService, galatKolom, pesanGalat } from '../services/disiplin.service'
import { muatReferensi, muatSaya } from '../stores/disiplin'
import type { IsianRegistrasi, PelaporJenis, ReferensiDisiplin } from '../types'

const router = useRouter()
const toast = useToast()

const referensi = ref<ReferensiDisiplin | null>(null)
const galatReferensi = ref('')
const menyimpan = ref(false)
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const hariIni = hariIniLokal()

const isian = reactive<IsianRegistrasi>({
  sumber: null,
  nomor_sumber: '',
  tgl_diterima: '',
  pelapor_jenis: 'pegawai',
  nip_pelapor: '',
  pelapor_nama: '',
  pelapor_kontak: '',
  asal_bukti: '',
  nip_terlapor: '',
  uraian: '',
})

const opsiSumber = computed(() => (referensi.value?.sumber ?? []).map((s) => ({ value: String(s.kode), label: s.label })))
const sumber = computed({
  get: () => (isian.sumber === null ? '' : String(isian.sumber)),
  set: (v: string) => (isian.sumber = v === '' ? null : Number(v)),
})
const pelaporJenis = computed({
  get: () => isian.pelapor_jenis as string,
  set: (v: string) => (isian.pelapor_jenis = v as PelaporJenis),
})

const keadaan = (kolom: string) => (galat.value[kolom] ? 'error' : 'default')

/** Pemeriksaan klien ringan (wajib isi); aturan mengikat tetap di backend (AC-D03.1). */
function periksa(): Record<string, string> {
  const g: Record<string, string> = {}
  if (isian.sumber === null) g.sumber = 'Jenis sumber wajib dipilih.'
  if (isian.tgl_diterima === '') g.tgl_diterima = 'Tanggal informasi diterima wajib diisi.'
  else if (isian.tgl_diterima > hariIni) g.tgl_diterima = 'Tanggal tidak boleh melewati hari ini.'
  if (isian.pelapor_jenis === 'pegawai' && !/^\d{18}$/.test(isian.nip_pelapor.trim())) g.nip_pelapor = 'NIP pelapor harus 18 digit.'
  if (isian.pelapor_jenis === 'manual' && isian.pelapor_nama.trim() === '') g.pelapor_nama = 'Nama pelapor wajib diisi.'
  if (isian.pelapor_jenis === 'anonim' && isian.asal_bukti.trim() === '') g.asal_bukti = 'Asal-usul bukti wajib diisi untuk laporan anonim.'
  if (!/^\d{18}$/.test(isian.nip_terlapor.trim())) g.nip_terlapor = 'NIP terlapor harus 18 digit.'
  if (isian.uraian.trim() === '') g.uraian = 'Uraian singkat wajib diisi.'
  return g
}

async function registrasi(): Promise<void> {
  galatUmum.value = ''
  galat.value = periksa()
  if (Object.keys(galat.value).length > 0) return
  menyimpan.value = true
  try {
    const detail = await disiplinService.registrasi(isian)
    toast.success(`Kasus ${detail.kasus.nomor} teregistrasi. Lanjutkan dengan mengunggah dokumen Tahap 1.`)
    void muatSaya(true)
    await router.push({ name: 'disiplin-kasus-detail', params: { id: detail.kasus.id } })
  } catch (err) {
    galat.value = galatKolom(err)
    galatUmum.value = pesanGalat(err, 'Registrasi gagal disimpan.')
  } finally {
    menyimpan.value = false
  }
}

onMounted(async () => {
  referensi.value = await muatReferensi()
  if (!referensi.value) galatReferensi.value = 'Data referensi gagal dimuat. Muat ulang halaman.'
})
</script>

<template>
  <section class="flex flex-col gap-4" data-testid="disiplin-registrasi">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">Registrasi Temuan</h1>
      <p class="text-sm text-v5-text-secondary">Catat informasi dugaan pelanggaran disiplin. Nomor kasus dibuat otomatis.</p>
    </div>

    <UiNotice v-if="galatReferensi" tone="danger">{{ galatReferensi }}</UiNotice>
    <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-registrasi-galat">{{ galatUmum }}</UiNotice>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
      <form class="flex flex-col gap-4" novalidate @submit.prevent="registrasi">
        <UiCard title="Sumber informasi">
          <div class="grid gap-4 sm:grid-cols-2">
            <UiSelect
              v-model="sumber"
              label="Jenis sumber"
              :options="opsiSumber"
              placeholder="Pilih jenis sumber"
              required
              :state="keadaan('sumber')"
              :help-text="galat.sumber"
              data-testid="disiplin-reg-sumber"
            />
            <UiTextField
              v-model="isian.tgl_diterima"
              type="date"
              label="Tanggal informasi diterima"
              :max="hariIni"
              required
              :state="keadaan('tgl_diterima')"
              :help-text="galat.tgl_diterima"
              data-testid="disiplin-reg-tgl"
            />
            <UiTextField
              v-model="isian.nomor_sumber"
              label="Nomor dokumen sumber"
              placeholder="Opsional"
              :max-chars="100"
              :state="keadaan('nomor_sumber')"
              :help-text="galat.nomor_sumber"
            />
          </div>
          <div class="mt-4">
            <UiTextarea
              v-model="isian.asal_bukti"
              label="Asal-usul bukti"
              :hint="isian.pelapor_jenis === 'anonim' ? 'Wajib untuk laporan anonim.' : 'Opsional.'"
              :required="isian.pelapor_jenis === 'anonim'"
              :max-chars="2000"
              :rows="3"
              :error="galat.asal_bukti"
              testid="disiplin-reg-asal-bukti"
            />
          </div>
        </UiCard>

        <UiCard title="Pelapor">
          <UiRadioGroup v-model="pelaporJenis" :options="OPSI_PELAPOR" label="Jenis pelapor" direction="column" />
          <div v-if="isian.pelapor_jenis === 'pegawai'" class="mt-4 max-w-sm">
            <UiTextField
              v-model="isian.nip_pelapor"
              label="NIP pelapor"
              inputmode="numeric"
              :max-chars="18"
              required
              :state="keadaan('nip_pelapor')"
              :help-text="galat.nip_pelapor ?? 'Identitas pelapor hanya dapat dibuka PIC dan setiap pembukaan dicatat.'"
              data-testid="disiplin-reg-nip-pelapor"
            />
          </div>
          <div v-else-if="isian.pelapor_jenis === 'manual'" class="mt-4 grid gap-4 sm:grid-cols-2">
            <UiTextField
              v-model="isian.pelapor_nama"
              label="Nama pelapor"
              :max-chars="150"
              required
              :state="keadaan('pelapor_nama')"
              :help-text="galat.pelapor_nama"
              data-testid="disiplin-reg-nama-pelapor"
            />
            <UiTextField
              v-model="isian.pelapor_kontak"
              label="Kontak pelapor"
              placeholder="Opsional"
              :max-chars="150"
              :state="keadaan('pelapor_kontak')"
              :help-text="galat.pelapor_kontak"
            />
          </div>
        </UiCard>

        <UiCard title="Pegawai yang dilaporkan">
          <div class="max-w-sm">
            <UiTextField
              v-model="isian.nip_terlapor"
              label="NIP terlapor"
              inputmode="numeric"
              :max-chars="18"
              required
              :state="keadaan('nip_terlapor')"
              :help-text="galat.nip_terlapor ?? 'Pegawai aktif berjenis PNS atau PPPK.'"
              data-testid="disiplin-reg-nip-terlapor"
            />
          </div>
          <div class="mt-4">
            <UiTextarea
              v-model="isian.uraian"
              label="Uraian singkat dugaan pelanggaran"
              :max-chars="2000"
              :rows="4"
              required
              :error="galat.uraian"
              testid="disiplin-reg-uraian"
            />
          </div>
        </UiCard>

        <div class="flex justify-end gap-2">
          <UiButton variant="secondary" appearance="outline" :to="{ name: 'disiplin-kasus' }">Batal</UiButton>
          <UiButton type="submit" :loading="menyimpan" :disabled="!referensi" data-testid="disiplin-reg-simpan">Registrasi</UiButton>
        </div>
      </form>

      <aside class="h-fit rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700" aria-label="Setelah registrasi">
        <h2 class="mb-2 font-semibold text-slate-900">Setelah registrasi</h2>
        <ol class="list-decimal space-y-1 pl-4">
          <li>Nomor kasus <span class="font-medium">DT-tahun-urut</span> dibuat otomatis.</li>
          <li>Unggah D1.2 (dokumen sumber) dan D1.3 (bukti awal) di halaman detail kasus.</li>
          <li>Pilih “Registrasi selesai, lanjut ke verifikasi” untuk masuk Tahap 2.</li>
        </ol>
      </aside>
    </div>
  </section>
</template>
