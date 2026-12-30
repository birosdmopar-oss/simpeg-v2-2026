<script setup lang="ts">
/**
 * Registrasi Temuan — Tahap 1 (PRD §7.3–7.4, prototipe v28 `vRegistrasi`; tanpa frame Figma, PN-D7). `POST disiplin/kasus`
 * → 201 detail, lalu pindah ke Detail Kasus untuk mengunggah D1.2/D1.3. Terlapor & pelapor pegawai dipilih lewat pencarian
 * nama/NIP (K-35); isian dipakai bersama ubah Tahap 1 (`FormRegistrasi`, K-36). CR-261: tombol Registrasi membuka
 * `ConfirmDialog` dulu (prototipe `CONF_ACT.registrasi`, FD-07); request dikirim sesudah dikonfirmasi.
 */
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiNotice, useToast } from '@/shared/ui'

import FormRegistrasi from '../components/FormRegistrasi.vue'
import { hariIniLokal, periksaRegistrasi } from '../kasus'
import { disiplinService, galatKolom, pesanGalat } from '../services/disiplin.service'
import { muatReferensi, muatSaya } from '../stores/disiplin'
import type { IsianRegistrasi, PegawaiRingkas, ReferensiDisiplin } from '../types'

const router = useRouter()
const toast = useToast()

const referensi = ref<ReferensiDisiplin | null>(null)
const galatReferensi = ref('')
const menyimpan = ref(false)
const konfirmasi = ref(false)
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const terlapor = ref<PegawaiRingkas | null>(null)
const pelaporPegawai = ref<PegawaiRingkas | null>(null)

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

function ubah(kolom: keyof IsianRegistrasi, nilai: string | number | null): void {
  ;(isian as Record<keyof IsianRegistrasi, unknown>)[kolom] = nilai
  delete galat.value[kolom]
}

function pilihTerlapor(p: PegawaiRingkas | null): void {
  terlapor.value = p
  ubah('nip_terlapor', p?.nip ?? '')
}

function pilihPelapor(p: PegawaiRingkas | null): void {
  pelaporPegawai.value = p
  ubah('nip_pelapor', p?.nip ?? '')
}

/** Periksa isian di klien; bila lolos, minta konfirmasi (CR-261). */
function mintaRegistrasi(): void {
  galatUmum.value = ''
  galat.value = periksaRegistrasi(isian, hariIniLokal())
  if (Object.keys(galat.value).length > 0) return
  konfirmasi.value = true
}

async function registrasi(): Promise<void> {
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
    konfirmasi.value = false
  }
}

onMounted(async () => {
  referensi.value = await muatReferensi()
  if (!referensi.value) galatReferensi.value = 'Data referensi gagal dimuat. Muat ulang halaman.'
})
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-registrasi">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Registrasi Temuan</h1>
        <p class="text-sm text-v5-text-secondary">Catat informasi dugaan pelanggaran disiplin. Nomor kasus dibuat otomatis.</p>
      </div>

      <UiNotice v-if="galatReferensi" tone="danger">{{ galatReferensi }}</UiNotice>
      <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-registrasi-galat">{{ galatUmum }}</UiNotice>

      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <form class="flex flex-col gap-4" novalidate @submit.prevent="mintaRegistrasi">
          <FormRegistrasi
            :isian="isian"
            :referensi="referensi"
            :galat="galat"
            :terlapor="terlapor"
            :pelapor-pegawai="pelaporPegawai"
            @ubah="ubah"
            @update:terlapor="pilihTerlapor"
            @update:pelapor-pegawai="pilihPelapor"
          />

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

      <ConfirmDialog
        v-model:open="konfirmasi"
        title="Registrasi temuan?"
        description="Temuan akan diregistrasi dan nomor kasus dibentuk otomatis."
        confirm-label="Ya, registrasi"
        :loading="menyimpan"
        keep-open
        @confirm="registrasi"
      />
    </section>
  </RedesignShell>
</template>
