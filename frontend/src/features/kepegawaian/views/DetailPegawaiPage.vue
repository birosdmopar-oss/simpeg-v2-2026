<script setup lang="ts">
/**
 * Halaman Detail Pegawai (§4.1.6) — Fase 3, B-20 (pemilik WS-2). Data dari `GET pegawai/{nip}`.
 *
 * Tab: "Data Umum" (biodata; tombol "Ubah Data Umum" bila `aksi.ubah_biodata`, form DataUmumForm B-03 MAKE-010:
 * Super Admin langsung, role lain lewat pengajuan + status pengajuan dari `pengajuan`) lalu tab riwayat dari DESCRIPTOR
 * backend (`data.tabs`, urutan backend) yang punya berkas registry `riwayat/jenis/<slug>.ts` dan `can_view = true`.
 * Tombol tambah/ubah/hapus/proses di setiap tab mengikuti `can_*` descriptor (RiwayatTabHost → RiwayatListSection).
 * Koreksi NIP (B-06, `aksi.koreksi_nip`) lewat menu ⋯ kartu identitas; sukses → pindah ke URL NIP baru.
 *
 * Galat: 403 (izin/lingkup — termasuk NIP yang tidak ada bagi role ber-lingkup), 404, 501 (stub) ditampilkan sebagai
 * keadaan halaman, tidak pernah sebagai data contoh. Cetak DRH, Arsip Data Umum (MAKE-014), hapus pegawai (B-05), dan Cetak Data Umum (CR-299) tersambung.
 *
 * CR-230 (P1-a Kelola Data V5, Figma 2431:23505 / 2431:24295 / 2431:24977 / 2508:222718): kartu kaca berjudul "Kelola Data"
 * membungkus kartu identitas + tab (garis bawah, P-25) + kartu isi; memuat = `UiContentSkeleton varian="detail"`; galat =
 * `UiStateMessage` (tombol "Coba lagi" + "Kembali ke Daftar Pegawai" tetap main, tautan "Hubungi Halo Simpeg" hanya bagi
 * role Halo, P-24); hasil simpan/ajukan/proses/hapus/koreksi = toast (teks tetap main; judul "Pengajuan terkirim", P-26).
 *
 * CR-243: tab terakhir "Riwayat Perubahan" hanya bila server mengirim `aksi.lihat_riwayat_perubahan` (role 1/3 dalam
 * lingkup, K-8/F-11). Query `?edit=data-umum` (⋮ "Edit Biodata" Daftar Pegawai, K-3) membuka form Data Umum hanya bila
 * `aksi.ubah_biodata`; query selalu dibuang sesudah dibaca — hak tetap dari server.
 *
 * CR-348 (Kelola Data V2, Figma "Flow 01 V2 · Biodata collapsible" `2897:181201`; putusan Horii 21-12 §5.5 — pengecualian
 * RULE tata letak ikut legacy khusus halaman ini): baris tab diganti tata letak dua kolom — kiri kartu profil vertikal
 * (PegawaiHeaderCard `vertikal`), kanan kartu bertumpuk Data Umum → Data Alamat → Data Keluarga → panel "Riwayat
 * Kepegawaian" yang bisa dibuka-tutup (RiwayatPanel; petak jenis dari descriptor + "Riwayat Perubahan"), lalu bagian jenis
 * terpilih di bawah panel. Alamat & Keluarga tampil sebagai kartu DAN tetap ada sebagai jenis di panel. `?tab=<jenis>` =
 * bagian jenis itu tampil (panel tertutup, "Dipilih: …", CR-350); tanpa `tab` / `tab=data-umum` / jenis tak dikenal = tanpa pilihan. Kunci pengajuan
 * per field (CR-228), proses, hak cetak (CR-299), `?edit=data-umum` tetap.
 */
import { ArrowLeft, Check, LifeBuoy, PencilLine, RotateCw, X } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import { Role } from '@/features/auth/types'
import { HALO_ROLES } from '@/features/halo-simpeg/constants'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiContentSkeleton, UiNotice, UiSkeleton, UiStateMessage, tipeStateKegagalan, useToast, type StateMessageType } from '@/shared/ui'

import DataUmumForm from '../components/DataUmumForm.vue'
import DataUmumView from '../components/DataUmumView.vue'
import KoreksiNipDialog from '../components/KoreksiNipDialog.vue'
import ArsipKepegawaianDialog from '../components/ArsipKepegawaianDialog.vue'
import PengajuanBiodataDialog from '../components/PengajuanBiodataDialog.vue'
import PerubahanBiodataTabel from '../components/PerubahanBiodataTabel.vue'
import PegawaiHeaderCard from '../components/PegawaiHeaderCard.vue'
import RiwayatPanel, { ID_ISI_RIWAYAT, idPetakRiwayat } from '../components/RiwayatPanel.vue'
import RiwayatPerubahanTab from '../components/RiwayatPerubahanTab.vue'
import RiwayatTabHost from '../riwayat/RiwayatTabHost.vue'
import { tabsFromDescriptors } from '../riwayat/registry'
import { ARSIP_ROLES, PEGAWAI_LIST_ROLES } from '../roles'
import { describeApiError, type ApiFailure } from '../services/apiErrors'
import { simpanBerkas } from '../services/berkasUnduhan'
import { pegawaiService } from '../services/pegawai.service'
import { teksKonfirmasiHapusPegawai } from '../teksHapusPegawai'
import type { ApprovalAksi } from '@/shared/components/approvalActions'

import type { BiodataResult, KoreksiNipResult, PegawaiDetail, PengajuanBiodataDetail, PerubahanBiodata, RiwayatMenu } from '../types'

const DATA_UMUM = 'data-umum'
const RIWAYAT_PERUBAHAN = 'riwayat-perubahan'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToast()

const nip = computed(() => String(route.params.nip ?? ''))
const detail = ref<PegawaiDetail | null>(null)
const loading = ref(true)
const failure = ref<ApiFailure | null>(null)
const confirmDelete = ref(false)
const editing = ref(false)
const koreksiOpen = ref(false)
const prosesOpen = ref(false)
const prosesMode = ref<ApprovalAksi>('setujui')
const busyDelete = ref(false)

const role = computed(() => auth.role)
/** Tombol "Arsip" (F-10): role 1–7. */
const canBukaArsip = computed(() => role.value !== null && ARSIP_ROLES.includes(role.value))
/**
 * Cetak DRH (MAKE-014, legacy print_drh UL_ALL; keputusan user Q-M6-5): role 2/6/7 hanya DRH sendiri, role lain yang boleh
 * melihat pegawai (lingkup ditegakkan server).
 */
const canPrint = computed(() => {
  if (role.value === null) return false
  if (([Role.PEGAWAI, Role.PTT, Role.PPPK] as number[]).includes(role.value)) return auth.user?.nip === nip.value
  return true
})
const mencetak = ref(false)

/** CR-299: Cetak Data Umum (legacy print_du) dan Cetak DRH — hak yang sama (`canPrint`), satu pintu supaya tidak dobel klik. */
async function cetak(jenis: 'data-umum' | 'drh'): Promise<void> {
  if (!detail.value || mencetak.value) return
  mencetak.value = true
  try {
    simpanBerkas(jenis === 'drh' ? await pegawaiService.drh(detail.value.nip) : await pegawaiService.dataUmum(detail.value.nip))
  } catch (error) {
    // CR-350 (QA Cetak `3222:16575`): toast galat berjudul "Gagal mencetak <jenis>"; isi tetap teks main.
    const label = jenis === 'drh' ? 'DRH' : 'Data Umum'
    toast.error(`Gagal mencetak ${label}: ${describeApiError(error).message}`, { title: `Gagal mencetak ${label}` })
  } finally {
    mencetak.value = false
  }
}
const canDelete = computed(() => role.value === Role.SUPER_ADMIN)

const riwayatTabs = computed(() => tabsFromDescriptors(detail.value?.tabs ?? []))
/** CR-348: isi panel Riwayat — jenis dari descriptor (urutan backend) + "Riwayat Perubahan" bila boleh. */
const menus = computed<RiwayatMenu[]>(() => [
  ...riwayatTabs.value.map((t) => ({ key: t.descriptor.jenis, label: t.descriptor.label, bisaTambah: t.descriptor.can_create })),
  ...(detail.value?.aksi?.lihat_riwayat_perubahan ? [{ key: RIWAYAT_PERUBAHAN, label: 'Riwayat Perubahan' }] : []),
])

/** `?tab=<jenis>` = jenis terpilih di panel Riwayat; selain jenis yang ada → DATA_UMUM (tanpa pilihan). */
const tab = computed<string>({
  get: () => {
    const q = String(route.query.tab ?? '')
    return menus.value.some((m) => m.key === q) ? q : DATA_UMUM
  },
  set: (key) => void router.replace({ query: { ...route.query, tab: key } }),
})
const activeTab = computed(() => riwayatTabs.value.find((t) => t.descriptor.jenis === tab.value) ?? null)

/** CR-348: kartu Data Alamat / Data Keluarga di atas panel — jenis yang sama dengan di panel (bila descriptor mengizinkan). */
const tabAlamat = computed(() => riwayatTabs.value.find((t) => t.descriptor.jenis === 'alamat') ?? null)
const tabKeluarga = computed(() => riwayatTabs.value.find((t) => t.descriptor.jenis === 'keluarga') ?? null)

/**
 * CR-350 (Q-350-2, ikut frame `2909:182431`): buka/tutup panel Riwayat tidak mengubah `?tab`; memilih jenis menutup panel
 * dan menampilkan bagiannya di bawah panel (kepala panel bersubjudul "Dipilih: …"). `?tab=<jenis>` = bagian tampil, panel
 * tertutup.
 */
const panelBuka = ref(false)
/** CR-361: alamat/keluarga bisa tampil di kartu dan di panel sekaligus; perubahan di satu sisi memuat ulang sisi lain. */
const muatKartu = ref(0)
const muatPanel = ref(0)
function pilihJenis(key: string): void {
  tab.value = key
  panelBuka.value = false
}

let requestId = 0
async function load(): Promise<void> {
  const current = ++requestId
  loading.value = true
  failure.value = null
  try {
    const result = await pegawaiService.detail(nip.value)
    if (current !== requestId) return
    detail.value = result
    bukaEditDariQuery(result)
  } catch (error) {
    if (current !== requestId) return
    detail.value = null
    failure.value = describeApiError(error)
  } finally {
    if (current === requestId) loading.value = false
  }
}
/** CR-243 (K-3): `?edit=data-umum` → buka form Data Umum bila server mengizinkan; query selalu dibuang. */
function bukaEditDariQuery(d: PegawaiDetail): void {
  if (route.query.edit === undefined) return
  const buka = route.query.edit === DATA_UMUM && d.aksi?.ubah_biodata === true
  const sisa = { ...route.query }
  delete sisa.edit
  if (buka) editing.value = true
  void router.replace({ query: buka ? { ...sisa, tab: DATA_UMUM } : sisa })
}

watch(nip, () => {
  editing.value = false
  void load()
}, { immediate: true })

const pengajuan = computed(() => detail.value?.pengajuan ?? null)
const jumlahPengajuanAktif = computed(() => detail.value?.pengajuan_aktif?.length ?? 0)
/** Arsip Data Umum = dialog arsip 37/38 (MAKE-014). */
const arsipOpen = ref(false)

/** Pemilik/pengaju melihat perubahan yang diajukannya (MAKE-014; `GET biodata/pengajuan/{id}` mengizinkan pemilik). */
const perubahanSaya = ref<PerubahanBiodata[] | null>(null)
const galatPerubahan = ref('')
watch(pengajuan, () => {
  perubahanSaya.value = null
  galatPerubahan.value = ''
})

async function lihatPerubahan(): Promise<void> {
  if (!pengajuan.value) return
  if (perubahanSaya.value) {
    perubahanSaya.value = null
    return
  }
  galatPerubahan.value = ''
  try {
    perubahanSaya.value = (await pegawaiService.pengajuan(pengajuan.value.id_pegawai_hist)).perubahan
  } catch (error) {
    galatPerubahan.value = describeApiError(error).message
  }
}

function onSaved(result: BiodataResult): void {
  editing.value = false
  if (result.jalur === 'langsung') toast.success('Data umum pegawai berhasil disimpan.')
  else toast.success('Perubahan data umum berhasil diajukan dan menunggu verifikasi admin.', { title: 'Pengajuan terkirim' })
  void load()
}

function bukaProses(mode: ApprovalAksi): void {
  prosesMode.value = mode
  prosesOpen.value = true
}

function onProcessed(hasil: PengajuanBiodataDetail): void {
  toast.success(Number(hasil.pengajuan.flag_update) === 3 ? 'Pengajuan perubahan data umum disetujui.' : 'Pengajuan perubahan data umum ditolak.')
  if (hasil.email_skipped) toast.warning('Email akun tidak diganti karena sudah dipakai akun lain.')
  void load()
}

async function hapusPegawai(): Promise<void> {
  confirmDelete.value = false
  if (!detail.value) return
  busyDelete.value = true
  try {
    await pegawaiService.hapus(detail.value.nip)
    toast.success('Pegawai dihapus permanen.')
    void router.push({ name: 'pegawai-list' })
  } catch (error) {
    toast.error(`Gagal menghapus pegawai: ${(isApiError(error) ? Object.values(error.errors ?? {})[0]?.[0] : undefined) ?? describeApiError(error).message}`)
  } finally {
    busyDelete.value = false
  }
}

function onKoreksi(result: KoreksiNipResult): void {
  toast.success(`NIP berhasil dikoreksi dari ${result.nip_lama} menjadi ${result.nip_baru}.`)
  void router.replace({ name: 'pegawai-detail', params: { nip: result.nip_baru }, query: route.query })
}

const failureTitle = computed(() => {
  switch (failure.value?.kind) {
    case 'not-found':
      return 'Pegawai tidak ditemukan'
    case 'forbidden':
      return 'Akses ditolak'
    case 'unavailable':
      return 'Data pegawai belum tersedia'
    default:
      return 'Data pegawai gagal dimuat'
  }
})

/** CR-230: ikon/nada State Message per jenis galat (jaringan = luring, CR-229). */
const failureType = computed<StateMessageType>(() => {
  switch (failure.value?.kind) {
    case 'not-found':
      return 'no-result'
    case 'forbidden':
      return 'no-permission'
    default:
      return tipeStateKegagalan(failure.value?.kind ?? 'other')
  }
})
const bisaCobaLagi = computed(() => failure.value?.kind === 'other' || failure.value?.kind === 'network')
/** P-24: tautan Halo Simpeg di state galat hanya untuk role yang boleh membuka Halo Simpeg. */
const bisaHalo = computed(() => bisaCobaLagi.value && role.value !== null && HALO_ROLES.includes(role.value))

/** CR-357 (U-10): judul = nama menu ("Kelola Data") untuk data sendiri; role yang melihat pegawai lain = "Data Pegawai". */
const bolehDaftar = computed(() => role.value !== null && PEGAWAI_LIST_ROLES.includes(role.value))
const judulHalaman = computed(() => (bolehDaftar.value ? 'Data Pegawai' : 'Kelola Data'))

/** D-F15: "Daftar Pegawai" hanya ditautkan bagi role yang boleh membukanya (1, 3, 4, 5, 8). */
const crumbs = computed(() => [
  { label: 'Beranda', to: { name: 'home' } },
  ...(bolehDaftar.value ? [{ label: 'Daftar Pegawai', to: { name: 'pegawai-list' } }] : []),
  { label: judulHalaman.value },
])
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard glass :title="judulHalaman" flush data-testid="kelola-data">
      <div class="border-t border-white/60">
        <!-- CR-348 (Figma Loading `2891:179867`): kerangka dua kolom — kartu profil + kartu Data Umum. -->
        <div v-if="loading" class="grid items-start gap-4 p-5 lg:grid-cols-[17.5rem_minmax(0,1fr)]" aria-busy="true">
          <div class="flex flex-col items-center gap-3 rounded-v5-lg border border-v5-border-subtle bg-white p-5" data-testid="skeleton-profil">
            <UiSkeleton shape="circle" width="6rem" class="h-24" />
            <UiSkeleton shape="title" width="70%" />
            <UiContentSkeleton varian="baris" :jumlah="3" label="Memuat data pegawai" />
            <UiSkeleton shape="button" width="100%" />
            <UiSkeleton shape="button" width="100%" />
          </div>
          <div class="rounded-v5-lg border border-v5-border-subtle bg-white px-5 py-4"><UiContentSkeleton varian="detail" label="Memuat data umum" /></div>
        </div>

        <div v-else-if="failure || !detail" class="m-5 rounded-card bg-white" data-testid="pegawai-failure" :data-kind="failure?.kind">
          <UiStateMessage :type="failureType" :title="failureTitle" :description="failure?.message" title-tag="h2">
            <template #actions>
              <UiButton v-if="bisaCobaLagi" variant="primary" data-testid="pegawai-retry" @click="load">
                <template #icon-left><RotateCw class="h-4 w-4" aria-hidden="true" /></template>
                Coba lagi
              </UiButton>
              <UiButton variant="primary" appearance="soft" :to="{ name: bolehDaftar ? 'pegawai-list' : 'home' }" data-testid="pegawai-kembali">
                <template #icon-left><ArrowLeft class="h-4 w-4" aria-hidden="true" /></template>
                {{ bolehDaftar ? 'Kembali ke Daftar Pegawai' : 'Kembali ke Beranda' }}
              </UiButton>
              <UiButton v-if="bisaHalo" variant="primary" appearance="ghost" :to="{ name: 'halo-simpeg' }" data-testid="pegawai-halo">
                <template #icon-left><LifeBuoy class="h-4 w-4" aria-hidden="true" /></template>
                Hubungi Halo Simpeg
              </UiButton>
            </template>
          </UiStateMessage>
        </div>

        <div v-else class="grid items-start gap-4 p-5 lg:grid-cols-[17.5rem_minmax(0,1fr)]" data-testid="kelola-data-isi">
          <aside aria-label="Profil pegawai">
            <PegawaiHeaderCard
              :detail="detail"
              :can-print="canPrint"
              :can-delete="canDelete"
              :can-koreksi-nip="detail.aksi?.koreksi_nip ?? false"
              :can-buka-arsip="canBukaArsip"
              :deleting="busyDelete"
              :printing="mencetak"
              vertikal
              :print-kinds="['data-umum', 'drh']"
              @koreksi-nip="koreksiOpen = true"
              @arsip="arsipOpen = true"
              @print="cetak"
              @delete="confirmDelete = true"
            />
          </aside>

          <div class="flex min-w-0 flex-col gap-4">
            <UiCard title="Data Umum" subtitle="Biodata pegawai" flush data-testid="kartu-data-umum">
              <template v-if="(detail.aksi?.ubah_biodata || detail.aksi?.proses_biodata) && !editing" #actions>
                <template v-if="detail.aksi?.proses_biodata && pengajuan && jumlahPengajuanAktif <= 1">
                  <UiButton variant="success" appearance="soft" data-testid="btn-setujui-pengajuan" @click="bukaProses('setujui')">
                    <template #icon-left><Check class="h-4 w-4" aria-hidden="true" /></template>
                    Setujui Pengajuan
                  </UiButton>
                  <UiButton variant="error" appearance="soft" data-testid="btn-tolak-pengajuan" @click="bukaProses('tolak')">
                    <template #icon-left><X class="h-4 w-4" aria-hidden="true" /></template>
                    Tolak Pengajuan
                  </UiButton>
                </template>
                <UiButton v-if="detail.aksi?.ubah_biodata" variant="secondary" appearance="soft" class="whitespace-nowrap" data-testid="btn-ubah-data-umum" @click="editing = true">
                  <template #icon-left><PencilLine class="h-4 w-4" aria-hidden="true" /></template>
                  Ubah Data Umum
                </UiButton>
              </template>
              <div class="mt-3 border-t border-slate-200">
                <UiNotice v-if="jumlahPengajuanAktif > 1" tone="info" class="mx-5 mt-4" data-testid="pengajuan-banyak">
                  Ada {{ jumlahPengajuanAktif }} pengajuan perubahan data umum yang menunggu verifikasi.
                  <RouterLink
                    v-if="detail.aksi?.proses_biodata"
                    :to="{ path: '/notifikasi/butuh-approval', query: { jenis: 'biodata', search: nip } }"
                    class="text-body2 font-medium text-brand-link hover:underline"
                    data-testid="link-antrean-biodata"
                  >Proses di Butuh Approval</RouterLink>
                </UiNotice>
                <UiNotice v-else-if="pengajuan?.flag_update === 1" tone="info" class="mx-5 mt-4" data-testid="pengajuan-status">
                  Pengajuan perubahan data umum sedang menunggu verifikasi admin.
                </UiNotice>
                <UiNotice v-else-if="pengajuan?.flag_update === 2" tone="danger" class="mx-5 mt-4" data-testid="pengajuan-status">
                  Pengajuan perubahan data umum ditolak{{ pengajuan.reason_note ? `: ${pengajuan.reason_note}` : '.' }}
                </UiNotice>
                <div v-if="pengajuan && !detail.aksi?.proses_biodata" class="mx-5 mt-2">
                  <button type="button" class="text-body2 font-medium text-brand-link hover:underline" data-testid="btn-lihat-perubahan" @click="lihatPerubahan">
                    {{ perubahanSaya ? 'Sembunyikan perubahan yang diajukan' : 'Lihat perubahan yang diajukan' }}
                  </button>
                  <UiNotice v-if="galatPerubahan" tone="danger" class="mt-2">{{ galatPerubahan }}</UiNotice>
                  <div v-if="perubahanSaya" class="mt-2 rounded-lg border border-slate-200 p-3" data-testid="perubahan-saya">
                    <PerubahanBiodataTabel :perubahan="perubahanSaya" />
                  </div>
                </div>
                <div v-if="editing" class="px-5 py-5">
                  <DataUmumForm :detail="detail" @saved="onSaved" @cancel="editing = false" />
                </div>
                <DataUmumView v-else :pegawai="detail" />
              </div>
            </UiCard>

            <div v-if="tabAlamat" data-testid="kartu-data-alamat">
              <RiwayatTabHost :key="`${detail.nip}-kartu-alamat`" :nip="detail.nip" :descriptor="tabAlamat.descriptor" :config="tabAlamat.config" :muat-ulang="muatKartu" @berubah="muatPanel++" />
            </div>
            <div v-if="tabKeluarga" data-testid="kartu-data-keluarga">
              <RiwayatTabHost :key="`${detail.nip}-kartu-keluarga`" :nip="detail.nip" :descriptor="tabKeluarga.descriptor" :config="tabKeluarga.config" :muat-ulang="muatKartu" @berubah="muatPanel++" />
            </div>

            <RiwayatPanel v-if="menus.length > 0" v-model:open="panelBuka" :model-value="tab" :menus="menus" @update:model-value="pilihJenis" />

            <div
              v-if="tab !== DATA_UMUM"
              :id="ID_ISI_RIWAYAT"
              role="tabpanel"
              :aria-labelledby="idPetakRiwayat(tab)"
              data-testid="riwayat-terpilih"
            >
              <RiwayatPerubahanTab v-if="tab === RIWAYAT_PERUBAHAN" :key="`${detail.nip}-${RIWAYAT_PERUBAHAN}`" :nip="detail.nip" />
              <RiwayatTabHost
                v-else-if="activeTab"
                :key="`${detail.nip}-${activeTab.descriptor.jenis}`"
                :nip="detail.nip"
                :descriptor="activeTab.descriptor"
                :config="activeTab.config"
                :muat-ulang="muatPanel"
                @berubah="muatKartu++"
              />
            </div>
          </div>
        </div>
      </div>
    </UiCard>

    <PengajuanBiodataDialog
      v-if="detail && pengajuan"
      v-model:open="prosesOpen"
      :mode="prosesMode"
      :id-hist="pengajuan.id_pegawai_hist"
      :nama="detail.nama"
      @processed="onProcessed"
      @stale="load"
    />

    <ArsipKepegawaianDialog v-if="detail" v-model:open="arsipOpen" :nip="detail.nip" :nama="detail.nama" />

    <KoreksiNipDialog
      v-if="detail"
      v-model:open="koreksiOpen"
      :nip="detail.nip"
      :nama="detail.nama"
      @done="onKoreksi"
    />

    <ConfirmDialog
      :open="confirmDelete"
      title="Hapus pegawai?"
      :description="detail ? teksKonfirmasiHapusPegawai(detail.nama, detail.nip) : ''"
      confirm-label="Ya, hapus"
      danger
      @update:open="(v) => (confirmDelete = v)"
      @confirm="hapusPegawai"
    />
  </RedesignShell>
</template>
