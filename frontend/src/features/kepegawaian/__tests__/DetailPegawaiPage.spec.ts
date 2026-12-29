/**
 * DetailPegawaiPage (B-20) — data dari GET pegawai/{nip}; tab = "Data Umum" + descriptor `data.tabs` (urutan backend,
 * hanya can_view, hanya jenis yang punya berkas registry; karpeg/kariskarsu tidak pernah jadi tab); keadaan galat
 * 403/404/501 tanpa data contoh; ?tab= tersimpan; aksi cetak/arsip/hapus memberi tahu belum tersedia.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { detail: vi.fn(), list: vi.fn(), updateBiodata: vi.fn(), koreksiNip: vi.fn(), foto: vi.fn(), pengajuan: vi.fn(), prosesPengajuan: vi.fn(), hapus: vi.fn(), fotoPengajuan: vi.fn(), drh: vi.fn(), dataUmum: vi.fn() },
}))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn().mockResolvedValue([]), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))
vi.mock('../services/lkh.service', () => ({
  lkhService: { list: vi.fn().mockResolvedValue({ items: [], meta: { page: 1, per_page: 20, total: 0 } }), opsi: vi.fn().mockResolvedValue(null), pdf: vi.fn(), remove: vi.fn() },
}))
vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { list: vi.fn().mockResolvedValue([]), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn() } }
})

import { Role, type RoleCode } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import { lampiranService } from '../services/lampiran.service'
import { lkhService } from '../services/lkh.service'
import { pegawaiService } from '../services/pegawai.service'
import DetailPegawaiPage from '../views/DetailPegawaiPage.vue'

import { apiError, descriptor, NIP, pegawaiDetail } from './fixtures'

const detail = vi.mocked(pegawaiService.detail)
const updateBiodata = vi.mocked(pegawaiService.updateBiodata)
const koreksiNip = vi.mocked(pegawaiService.koreksiNip)
const pengajuanDetail = vi.mocked(pegawaiService.pengajuan)
const prosesPengajuan = vi.mocked(pegawaiService.prosesPengajuan)
const hapus = vi.mocked(pegawaiService.hapus)
const fotoPengajuan = vi.mocked(pegawaiService.fotoPengajuan)

const TABS = [
  descriptor('jabatan', 'Riwayat Jabatan'),
  descriptor('pendidikan', 'Riwayat Pendidikan'),
  descriptor('kgb', 'Riwayat KGB', { can_view: false }),
  descriptor('karpeg', 'Karpeg'),
  descriptor('lkh', 'Laporan Kerja Harian'),
]

async function mountDetail(path = `/pegawai/${NIP}`, role: RoleCode = Role.SUPER_ADMIN, nipAkun: string | null = null) {
  loginAs(role, { nip: nipAkun })
  const router = createShellRouter()
  await router.push(path)
  await router.isReady()
  const wrapper = mount(DetailPegawaiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const tabLabels = (w: ReturnType<typeof mount>) => w.findAll('[role="tab"]').map((t) => t.text())

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

/** CR-230: hasil aksi tampil sebagai toast (bukan UiNotice di halaman). */
const toastTeks = () => useToast().items.value.map((t) => `${t.title ?? ''}|${t.message}`)

beforeEach(() => {
  useToast().clear()
  detail.mockReset()
  detail.mockResolvedValue(pegawaiDetail(TABS))
})

describe('DetailPegawaiPage — data', () => {
  it.each([
    { jumlah: 2, proses: true },
    { jumlah: 2, proses: false },
    { jumlah: 1, proses: true },
  ])('jumlah pengajuan aktif $jumlah dengan hak proses $proses', async ({ jumlah, proses }) => {
    const aktif = Array.from({ length: jumlah }, (_, i) => ({
      id_pegawai_hist: 9 + i, kolom_diajukan: [i ? 'email' : 'agama'], label_kolom: [i ? 'Email' : 'Agama'], versi: null, created_at: null,
    }))
    detail.mockResolvedValue(pegawaiDetail(TABS, {}, {
      pengajuan_aktif: aktif,
      pengajuan: { id_pegawai_hist: 8 + jumlah, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null },
      aksi: { ubah_biodata: true, ubah_langsung: proses, koreksi_nip: proses, proses_biodata: proses },
    }))
    const { wrapper, router } = await mountDetail(`/pegawai/${NIP}`, proses ? Role.SUPER_ADMIN : Role.PEGAWAI)
    const notice = wrapper.find('[data-testid="pengajuan-banyak"]')
    const tautan = wrapper.find('[data-testid="link-antrean-biodata"]')
    expect(notice.exists()).toBe(jumlah > 1)
    if (jumlah > 1) expect(notice.text()).toContain('Ada 2 pengajuan perubahan data umum yang menunggu verifikasi.')
    expect(tautan.exists()).toBe(jumlah > 1 && proses)
    if (jumlah > 1 && proses) {
      // CR-240 (K-12): antrean biodata = Notifikasi → Butuh Approval, terfilter jenis biodata + NIP pegawai ini.
      expect(tautan.text()).toBe('Proses di Butuh Approval')
      expect(tautan.attributes('href')).toBe(router.resolve({ path: '/notifikasi/butuh-approval', query: { jenis: 'biodata', search: NIP } }).href)
      expect(tautan.attributes('href')).toBe(`/notifikasi/butuh-approval?jenis=biodata&search=${NIP}`)
    }
    expect(wrapper.find('[data-testid="pengajuan-status"]').exists()).toBe(jumlah === 1)
    expect(wrapper.find('[data-testid="btn-setujui-pengajuan"]').exists()).toBe(jumlah === 1 && proses)
    expect(wrapper.find('[data-testid="btn-tolak-pengajuan"]').exists()).toBe(jumlah === 1 && proses)
  })

  it('memanggil GET pegawai/{nip}; kartu identitas dari kolom DDL (glr_awal, nama, glr_akhir, status, tgl_lahir)', async () => {
    const { wrapper } = await mountDetail()
    expect(detail).toHaveBeenCalledWith(NIP)
    expect(wrapper.get('[data-testid="pegawai-name"]').text()).toBe('Dr. Budi Contoh, S.E., M.M.')
    expect(wrapper.get('[data-testid="pegawai-status"]').text()).toBe('Aktif')
    expect(wrapper.get('[data-testid="pegawai-header"]').text()).toContain('1 Januari 1990')
    // CR-049 D-F8: jenis pegawai badge berwarna + QR berisi NIP (dibangkitkan lokal).
    expect(wrapper.get('[data-testid="pegawai-jenis"]').classes()).toContain('text-brand-tertiary')
    await vi.waitFor(() => expect(wrapper.get('[data-testid="pegawai-qr"]').attributes('src')).toMatch(/^data:image\/png;base64,/))
    expect(wrapper.get('[data-testid="pegawai-qr"]').attributes('alt')).toBe(`Kode QR NIP ${NIP}`)
  })

  it('CR-051 R1D-F1: badge jenis dari id_jenis_pegawai (string API, nama master panjang)', async () => {
    detail.mockResolvedValue(pegawaiDetail(TABS, { id_jenis_pegawai: '6' as never, jenis_pegawai: 'Pegawai Pemerintah dengan Perjanjian Kerja' }))
    const { wrapper } = await mountDetail()
    expect(wrapper.get('[data-testid="pegawai-jenis"]').classes()).toContain('bg-info-soft')
    expect(wrapper.get('[data-testid="pegawai-jenis"]').text()).toBe('Pegawai Pemerintah dengan Perjanjian Kerja')
    // CR-054 (QA R2-I1): satu baris, dibatasi lebar wadah (elipsis di 390), teks penuh di title.
    const badge = wrapper.get('[data-testid="pegawai-jenis"]')
    expect(badge.classes()).toEqual(expect.arrayContaining(['whitespace-nowrap', 'max-w-full']))
    expect(badge.attributes('title')).toBeUndefined()
    expect(badge.attributes('data-tooltip')).toBe('Pegawai Pemerintah dengan Perjanjian Kerja')
    expect(badge.element.parentElement?.className).toContain('min-w-0')
  })

  it('tab Data Umum (bawaan) menampilkan biodata kolom pegawai, hanya-lihat sampai "Ubah Data Umum" dipilih', async () => {
    detail.mockResolvedValue(pegawaiDetail(TABS, {}, { aksi: { ubah_biodata: false, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    const { wrapper } = await mountDetail()
    const du = wrapper.get('[data-testid="data-umum"]')
    expect(du.get('[data-field="bpjs_kes"]').text()).toContain('0001234567890')
    expect(du.get('[data-field="jenis_kelamin"]').text()).toContain('Laki-laki')
    expect(du.get('[data-field="status_pernikahan"]').text()).toContain('Menikah')
    expect(du.get('[data-field="npwp"]').text()).toContain('—')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('[data-testid="btn-ubah-data-umum"]').exists()).toBe(false)
  })

  it('CR-361: tempat lahir LAIN-LAIN menampilkan nama yang diketik', async () => {
    detail.mockResolvedValue(pegawaiDetail(TABS, { kabupaten_kota_lahir: 'LAIN-LAIN', kabupaten_kota_lahir_lain: 'Leiden', provinsi_lahir: 'LAIN-LAIN', provinsi_lahir_lain: 'Belanda' }))
    const { wrapper } = await mountDetail()
    const teks = wrapper.get('[data-testid="data-umum"]').text()
    expect(teks).toContain('Leiden')
    expect(teks).toContain('Belanda')
    expect(teks).not.toContain('LAIN-LAIN')
  })

  it('"Ubah Data Umum" (aksi.ubah_biodata) membuka form; pengajuan → konfirmasi (P-15) → toast "Pengajuan terkirim" + detail dimuat ulang', async () => {
    detail.mockResolvedValue(
      pegawaiDetail(TABS, { npwp: '1', bpjs_kes: '2', no_taspen: '3', jenis_kerabat: 'Anak', no_telp_kerabat: '4', ada_foto: true }, {
        aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false },
        pengajuan: { id_pegawai_hist: 9, flag_update: 2, reason_note: 'Lengkapi NPWP', created_at: null, updated_at: null, notif_date: null },
      }),
    )
    updateBiodata.mockResolvedValue({ jalur: 'pengajuan', pegawai: pegawaiDetail(), pengajuan: null })
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.PEGAWAI)

    expect(wrapper.get('[data-testid="pengajuan-status"]').text()).toContain('ditolak: Lengkapi NPWP')
    await wrapper.get('[data-testid="btn-ubah-data-umum"]').trigger('click')
    expect(wrapper.find('[data-testid="data-umum-form"]').exists()).toBe(true)

    await wrapper.get('[data-testid="data-umum-form"] form').trigger('submit')
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    await vi.waitFor(() => expect(document.body.querySelector('[role="alertdialog"]')?.textContent ?? '').toContain('Ajukan perubahan data?'))
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.includes('Ya, ajukan'))?.click()

    await vi.waitFor(() => expect(updateBiodata).toHaveBeenCalledWith(NIP, expect.objectContaining({ no_telp_kerabat: '4' }), null))
    await vi.waitFor(() => expect(toastTeks()).toContain('Pengajuan terkirim|Perubahan data umum berhasil diajukan dan menunggu verifikasi admin.'))
    await vi.waitFor(() => expect(detail).toHaveBeenCalledTimes(2))
    await vi.waitFor(() => expect(wrapper.find('[data-testid="data-umum-form"]').exists()).toBe(false))
  })

  it.each([
    [Role.SUPER_ADMIN, '/pegawai', 'Kembali ke Daftar Pegawai', 'Data Pegawai'],
    [Role.PEGAWAI, '/', 'Kembali ke Beranda', 'Kelola Data'],
  ] as const)('CR-357 (U-10, U-13) role %i: tombol kembali ke %s dan judul sesuai menu', async (role, tujuan, label, judul) => {
    detail.mockRejectedValue(apiError(403))
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, role)
    const tombol = wrapper.get('[data-testid="pegawai-kembali"]')
    expect(tombol.text()).toBe(label)
    expect(tombol.attributes('href')).toBe(tujuan)
    expect(wrapper.get('[data-testid="kelola-data"] h2').text()).toBe(judul)
  })

  it.each([
    [404, 'not-found', 'Pegawai tidak ditemukan'],
    [403, 'forbidden', 'Akses ditolak'],
    [501, 'unavailable', 'Data pegawai belum tersedia'],
  ] as const)('galat %i → keadaan "%s" tanpa data contoh', async (status, kind, title) => {
    detail.mockRejectedValue(apiError(status))
    const { wrapper } = await mountDetail()
    const card = wrapper.get('[data-testid="pegawai-failure"]')
    expect(card.attributes('data-kind')).toBe(kind)
    expect(card.text()).toContain(title)
    expect(wrapper.find('[data-testid="pegawai-header"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pegawai-retry"]').exists()).toBe(false)
  })

  it('CR-230 + CR-348: bingkai kaca "Data Pegawai" berisi kartu profil vertikal (kiri) dan kartu Data Umum + panel Riwayat tertutup (kanan)', async () => {
    // CR-348 (putusan Horii 21-12 §5.5): baris tab garis bawah (P-25) diganti panel "Riwayat Kepegawaian" yang bisa dibuka-tutup.
    const { wrapper } = await mountDetail()
    const bingkai = wrapper.get('[data-testid="kelola-data"]')
    expect(bingkai.attributes('data-glass')).toBe('true')
    expect(bingkai.get('h2').text()).toBe('Data Pegawai')
    expect(bingkai.get('aside [data-testid="pegawai-header"]').attributes('data-vertikal')).toBe('true')
    expect(bingkai.find('[data-testid="kartu-data-umum"] [data-testid="data-umum"]').exists()).toBe(true)
    const toggle = bingkai.get('[data-testid="riwayat-panel-toggle"]')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(bingkai.find('[role="tab"][aria-selected="true"]').exists()).toBe(false)
    expect(bingkai.find('[data-testid="riwayat-terpilih"]').exists()).toBe(false)
  })

  it('CR-230: memuat → skeleton detail di dalam bingkai (aria-busy), bukan blok pulse', async () => {
    detail.mockReturnValue(new Promise(() => {}))
    const { wrapper } = await mountDetail()
    const sibuk = wrapper.get('[data-testid="kelola-data"] [aria-busy="true"]')
    expect(sibuk.find('[data-ui="content-skeleton"][data-varian="detail"]').exists()).toBe(true)
    expect(wrapper.find('.animate-pulse.h-40').exists()).toBe(false)
  })

  it.each([
    [404, 'no-result'],
    [403, 'no-permission'],
    [501, 'no-data'],
    [500, 'error'],
    [null, 'offline'],
  ] as const)('CR-230: galat %s → UiStateMessage tipe %s', async (status, tipe) => {
    detail.mockRejectedValue(apiError(status))
    const { wrapper } = await mountDetail()
    expect(wrapper.get('[data-testid="pegawai-failure"] [data-state]').attributes('data-state')).toBe(tipe)
  })

  it('CR-230 (P-24): galat jaringan/lainnya → "Coba lagi" memuat ulang; tautan "Hubungi Halo Simpeg" hanya untuk role Halo', async () => {
    detail.mockRejectedValueOnce(apiError(500))
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.PEGAWAI)
    expect(wrapper.get('[data-testid="pegawai-halo"]').text()).toContain('Hubungi Halo Simpeg')
    await wrapper.get('[data-testid="pegawai-retry"]').trigger('click')
    await flushPromises()
    expect(detail).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[data-testid="pegawai-failure"]').exists()).toBe(false)
  })

  it('CR-230 (P-24): role di luar Halo Simpeg (Pimpinan) tidak diberi tautan Halo', async () => {
    detail.mockRejectedValue(apiError(null))
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.PIMPINAN)
    expect(wrapper.find('[data-testid="pegawai-retry"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="pegawai-halo"]').exists()).toBe(false)
  })
})

describe('DetailPegawaiPage — tab dari descriptor', () => {
  it('urutan backend; can_view=false dan karpeg dibuang; lkh (non-engine) tetap tab', async () => {
    const { wrapper } = await mountDetail()
    // CR-348: Data Umum kini kartu sendiri, bukan petak di panel Riwayat.
    expect(tabLabels(wrapper)).toEqual(['Riwayat Jabatan', 'Riwayat Pendidikan', 'Laporan Kerja Harian'])
  })

  it('memilih tab merender RiwayatTabHost jenis itu dan menyimpan ?tab=<slug>', async () => {
    const { wrapper, router } = await mountDetail()
    await wrapper.findAll('[role="tab"]').find((t) => t.text() === 'Riwayat Pendidikan')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.tab).toBe('pendidikan')
    expect(wrapper.find('[data-testid="riwayat-section-pendidikan"]').exists()).toBe(true)
  })

  it('?tab=lkh memilih tab non-engine LKH (GET lkh?nip=, MAKE-014; panel tertutup "Dipilih", CR-350); ?tab yang tidak ada di descriptor → tanpa pilihan', async () => {
    const lkh = await mountDetail(`/pegawai/${NIP}?tab=lkh`)
    expect(lkh.wrapper.get('[data-testid="riwayat-panel-toggle"]').attributes('aria-expanded')).toBe('false')
    expect(lkh.wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Laporan Kerja Harian')
    expect(lkh.wrapper.find('[data-testid="riwayat-belum-tersedia"]').exists()).toBe(false)
    expect(lkh.wrapper.find('[data-testid="lkh-tab-table"]').exists()).toBe(true)
    expect(vi.mocked(lkhService.list)).toHaveBeenCalledWith({ page: 1, per_page: 20, nip: NIP })
    lkh.wrapper.unmount()

    const { wrapper } = await mountDetail(`/pegawai/${NIP}?tab=kgb`)
    expect(wrapper.find('[role="tab"][aria-selected="true"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="riwayat-panel-toggle"]').attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-testid="kartu-data-umum"]').exists()).toBe(true)
  })

  it('descriptor kosong → hanya kartu Data Umum, tanpa panel Riwayat', async () => {
    detail.mockResolvedValue(pegawaiDetail([]))
    const { wrapper } = await mountDetail()
    expect(tabLabels(wrapper)).toEqual([])
    expect(wrapper.find('[data-testid="riwayat-panel"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="kartu-data-umum"]').exists()).toBe(true)
  })
})

describe('DetailPegawaiPage — aksi kartu', () => {
  it('Cetak DRH (legacy UL_ALL): 1/3/4/5/8 ya; 2/6/7 hanya miliknya; Hapus (⋯) hanya Super Admin', async () => {
    for (const [role, nipAkun, print, more] of [
      [Role.SUPER_ADMIN, null, true, true],
      [Role.PIMPINAN, null, true, false],
      [Role.PEGAWAI, NIP, true, false],
      [Role.PEGAWAI, '198501012010011002', false, false],
      [Role.PTT, null, false, false],
    ] as const) {
      detail.mockResolvedValue(pegawaiDetail(TABS, {}, { aksi: { ubah_biodata: false, ubah_langsung: false, koreksi_nip: role === Role.SUPER_ADMIN, proses_biodata: false } }))
      const { wrapper } = await mountDetail(`/pegawai/${NIP}`, role, nipAkun)
      expect(wrapper.find('[data-testid="btn-cetak"]').exists(), `cetak role ${role}`).toBe(print)
      expect(wrapper.find('[data-testid="btn-more"]').exists(), `hapus role ${role}`).toBe(more)
      wrapper.unmount()
    }
  })

  it('breadcrumb: "Daftar Pegawai" hanya ditautkan bagi role daftar (D-F15)', async () => {
    const admin = await mountDetail()
    expect(admin.wrapper.find('nav[aria-label="Jejak halaman"] a[href="/pegawai"]').exists()).toBe(true)
    admin.wrapper.unmount()
    const milik = await mountDetail(`/pegawai/${NIP}`, Role.PEGAWAI, NIP)
    expect(milik.wrapper.get('nav[aria-label="Jejak halaman"]').text()).not.toContain('Daftar Pegawai')
  })

  it('CR-299 Cetak: menu berisi dua item (Cetak Data Umum, Cetak DRH); DRH mengunduh PDF dari server', async () => {
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:drh'), revokeObjectURL: vi.fn() })
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.mocked(pegawaiService.drh).mockResolvedValue({ blob: new Blob(['%PDF']), nama: `drh_${NIP}_20261013.pdf` })
    const { wrapper } = await mountDetail()
    await wrapper.get('[data-testid="btn-cetak"]').trigger('click')
    await flushPromises()
    expect([...document.body.querySelectorAll<HTMLElement>('[data-action^="cetak-"]')].map((e) => [e.dataset.action, e.textContent?.trim()])).toEqual([
      ['cetak-data-umum', 'Cetak Data Umum'],
      ['cetak-drh', 'Cetak DRH'],
    ])
    document.body.querySelector<HTMLElement>('[data-action="cetak-drh"]')?.click()
    await flushPromises()
    expect(pegawaiService.drh).toHaveBeenCalledWith(NIP)
    expect(pegawaiService.dataUmum).not.toHaveBeenCalled()
    expect(klik).toHaveBeenCalled()
    klik.mockRestore()
  })

  it('CR-299 Cetak → Data Umum: unduh PDF dari server memakai nama berkas server; DRH tidak ikut dipanggil', async () => {
    const buat = vi.fn(() => 'blob:du')
    Object.assign(URL, { createObjectURL: buat, revokeObjectURL: vi.fn() })
    let namaUnduhan = ''
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      namaUnduhan = this.download
    })
    vi.mocked(pegawaiService.drh).mockClear()
    vi.mocked(pegawaiService.dataUmum).mockResolvedValue({ blob: new Blob(['%PDF']), nama: `du_${NIP}_20261215.pdf` })
    const { wrapper } = await mountDetail()
    await wrapper.get('[data-testid="btn-cetak"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-action="cetak-data-umum"]')?.click()
    await flushPromises()
    expect(pegawaiService.dataUmum).toHaveBeenCalledWith(NIP)
    expect(pegawaiService.drh).not.toHaveBeenCalled()
    expect(klik).toHaveBeenCalledTimes(1)
    expect(namaUnduhan).toBe(`du_${NIP}_20261215.pdf`)
    klik.mockRestore()
  })

  it('CR-299 Cetak Data Umum gagal: toast galat dengan pesan server, tanpa unduhan', async () => {
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    vi.mocked(pegawaiService.dataUmum).mockRejectedValue(apiError(403))
    const { wrapper } = await mountDetail()
    await wrapper.get('[data-testid="btn-cetak"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-action="cetak-data-umum"]')?.click()
    await flushPromises()
    expect(useToast().items.value.map((t) => t.message).join(' ')).toContain('Gagal mencetak Data Umum')
    expect(klik).not.toHaveBeenCalled()
    klik.mockRestore()
  })

  it('Koreksi NIP (⋯, aksi.koreksi_nip): isi → tinjau → konfirmasi → pindah ke URL NIP baru', async () => {
    const BARU = '199001012015011999'
    koreksiNip.mockResolvedValue({ nip_lama: NIP, nip_baru: BARU, tabel: {}, dilewati: [], sesi_dicabut: 0 })
    const { wrapper, router } = await mountDetail()

    await wrapper.get('[data-testid="btn-more"]').trigger('click')
    await flushPromises()
    const item = document.body.querySelector<HTMLElement>('[data-action="koreksi-nip"]')
    expect(item).not.toBeNull()
    item?.click()
    await flushPromises()

    const dialog = () => document.body.querySelector('[data-testid="koreksi-nip-dialog"]')
    expect(dialog()).not.toBeNull()
    const input = document.body.querySelector<HTMLInputElement>('[data-testid="koreksi-nip-input"] input, input[data-testid="koreksi-nip-input"]')
    expect(input).not.toBeNull()
    if (input) {
      input.value = BARU
      input.dispatchEvent(new Event('input'))
    }
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="koreksi-nip-lanjut"]')?.click()
    await flushPromises()
    expect(document.body.querySelector('[data-testid="koreksi-nip-tinjau"]')?.textContent).toContain(BARU)
    document.body.querySelector<HTMLElement>('[data-testid="koreksi-nip-konfirmasi"]')?.click()
    await flushPromises()

    expect(koreksiNip).toHaveBeenCalledWith(NIP, BARU)
    expect(router.currentRoute.value.params.nip).toBe(BARU)
  })

  it('B-04: aksi.proses_biodata → "Tolak Pengajuan" membuka ApprovalDialog dengan perbandingan; alasan wajib; kirim proses', async () => {
    const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
    detail.mockResolvedValue(pegawaiDetail(TABS, {}, { pengajuan: menunggu, aksi: { ubah_biodata: true, ubah_langsung: true, koreksi_nip: true, proses_biodata: true } }))
    pengajuanDetail.mockResolvedValue({
      pengajuan: { ...menunggu, nip: NIP, nama: 'Budi Contoh', ada_foto: false },
      pegawai: { nip: NIP, nama: 'Budi Contoh', ada_foto: false, email: 'a@contoh.test' },
      perubahan: [{ kolom: 'no_hp', lama: '0811', baru: '0822' }, { kolom: 'foto', lama: false, baru: true }],
      can_process: true,
    })
    prosesPengajuan.mockResolvedValue({
      pengajuan: { ...menunggu, flag_update: 2, nip: NIP, nama: 'Budi Contoh', ada_foto: false },
      pegawai: { nip: NIP, nama: 'Budi Contoh', ada_foto: false, email: null },
      perubahan: [],
      can_process: false,
      email_skipped: true,
    })
    const { wrapper } = await mountDetail()

    await wrapper.get('[data-testid="btn-tolak-pengajuan"]').trigger('click')
    await flushPromises()
    expect(pengajuanDetail).toHaveBeenCalledWith(9)
    const diff = document.body.querySelector('[data-testid="pengajuan-diff"]')
    expect(diff?.querySelector('[data-kolom="no_hp"]')?.textContent).toContain('0822')
    expect(diff?.querySelector('[data-kolom="foto"]')?.textContent).toContain('Ada foto')

    const textarea = document.body.querySelector<HTMLTextAreaElement>('[data-testid="approval-dialog"] textarea, textarea')
    expect(textarea).not.toBeNull()
    if (textarea) {
      textarea.value = 'Lengkapi NPWP'
      textarea.dispatchEvent(new Event('input'))
    }
    await flushPromises()
    const tolak = [...document.body.querySelectorAll<HTMLButtonElement>('button')].filter((b) => b.textContent?.trim() === 'Tolak').at(-1)
    tolak?.click()
    await vi.waitFor(() => expect(prosesPengajuan).toHaveBeenCalledWith(9, { aksi: 'tolak', reason_note: 'Lengkapi NPWP', versi: null }))
    await vi.waitFor(() => expect(toastTeks()).toContain('|Pengajuan perubahan data umum ditolak.'))
    // CR-361: email yang dilewati server diberitahukan ke pemroses.
    expect(toastTeks()).toContain('|Email akun tidak diganti karena sudah dipakai akun lain.')
  })

  it('MAKE-014: pemilik melihat perubahan yang diajukannya (tanpa tombol proses)', async () => {
    const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
    detail.mockResolvedValue(pegawaiDetail(TABS, {}, { pengajuan: menunggu, aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    pengajuanDetail.mockResolvedValue({
      pengajuan: { ...menunggu, nip: NIP, nama: 'Budi Contoh', ada_foto: false },
      pegawai: { nip: NIP, nama: 'Budi Contoh', ada_foto: false, email: null },
      perubahan: [{ kolom: 'no_hp', lama: '0811', baru: '0822' }],
      can_process: false,
    })
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.PEGAWAI)

    expect(wrapper.find('[data-testid="btn-tolak-pengajuan"]').exists()).toBe(false)
    await wrapper.get('[data-testid="btn-lihat-perubahan"]').trigger('click')
    await flushPromises()
    expect(pengajuanDetail).toHaveBeenCalledWith(9)
    expect(wrapper.get('[data-testid="perubahan-saya"] [data-kolom="no_hp"]').text()).toContain('0822')

    await wrapper.get('[data-testid="btn-lihat-perubahan"]').trigger('click')
    expect(wrapper.find('[data-testid="perubahan-saya"]').exists()).toBe(false)
  })

  it('B-04: foto pengajuan tampil (object URL dicabut saat ditutup); can_process false → peringatan + tombol nonaktif', async () => {
    const create = vi.fn(() => 'blob:pengajuan')
    const revoke = vi.fn()
    Object.assign(URL, { createObjectURL: create, revokeObjectURL: revoke })
    const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
    detail.mockResolvedValue(pegawaiDetail(TABS, {}, { pengajuan: menunggu, aksi: { ubah_biodata: true, ubah_langsung: true, koreksi_nip: true, proses_biodata: true } }))
    pengajuanDetail.mockResolvedValue({
      pengajuan: { ...menunggu, nip: NIP, nama: 'Budi Contoh', ada_foto: true },
      pegawai: { nip: NIP, nama: 'Budi Contoh', ada_foto: true, email: null },
      perubahan: [{ kolom: 'foto', lama: true, baru: true }],
      can_process: false,
    })
    fotoPengajuan.mockResolvedValue(new Blob(['x'], { type: 'image/png' }))
    const { wrapper } = await mountDetail()

    await wrapper.get('[data-testid="btn-setujui-pengajuan"]').trigger('click')
    await flushPromises()

    await vi.waitFor(() => expect(document.body.querySelector('[data-testid="pengajuan-foto"]')?.getAttribute('src')).toBe('blob:pengajuan'))
    expect(fotoPengajuan).toHaveBeenCalledWith(9)
    expect(document.body.querySelector('[data-testid="pengajuan-tidak-bisa-diproses"]')).not.toBeNull()
    // CR-232 (A13-4): UiNotice V5 berjudul; teks isi tetap main.
    expect(document.body.querySelector('[data-testid="pengajuan-tidak-bisa-diproses"]')?.textContent).toContain('Pengajuan tidak dapat diproses')
    expect(document.body.querySelector('[data-testid="pengajuan-tidak-bisa-diproses"]')?.textContent).toContain('sudah diproses atau di luar lingkup Anda')
    expect(document.body.querySelector<HTMLButtonElement>('[data-testid="approval-confirm"]')?.disabled).toBe(true)

    // Tutup dialog → object URL dicabut.
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Batal')?.click()
    await vi.waitFor(() => expect(revoke).toHaveBeenCalledWith('blob:pengajuan'))
  })

  it('B-05: ⋯ "Hapus Pegawai" → konfirmasi (permanen) → DELETE pegawai/{nip} → kembali ke daftar', async () => {
    hapus.mockResolvedValue({ deleted: true, soft_delete: false, item: pegawaiDetail() })
    const { wrapper, router } = await mountDetail()
    await wrapper.get('[data-testid="btn-more"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-action="hapus-pegawai"]')?.click()
    await flushPromises()
    // CR-219 R1: kalimat yang sama dengan Daftar Pegawai (satu fungsi teks), sesuai perilaku backend.
    const dialog = document.body.querySelector('[role="alertdialog"]') as HTMLElement
    expect(document.getElementById(dialog.getAttribute('aria-describedby') ?? '')?.textContent?.trim()).toBe(
      `Apakah Anda yakin akan menghapus data pegawai ${pegawaiDetail().nama} (${NIP})? Data dan foto pegawai dihapus PERMANEN. ` +
        'Akun login pegawai ini dinonaktifkan dan dilepas dari NIP (tidak ikut dihapus). ' +
        'Pegawai yang masih punya data terkait (riwayat, jabatan, pengajuan, dll.) tidak dapat dihapus.',
    )
    expect(dialog.textContent).not.toContain('atau akun login tidak dapat dihapus')
    const ya = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
    ya?.click()
    await vi.waitFor(() => expect(hapus).toHaveBeenCalledWith(NIP))
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('pegawai-list'))
  })

  it('"Arsip Data Umum" membuka arsip Data Umum (38) & Arsip Status (37) dengan id_entri = NIP (MAKE-014)', async () => {
    const { wrapper } = await mountDetail()
    await wrapper.get('[data-testid="btn-arsip"]').trigger('click')
    await flushPromises()

    expect(document.body.querySelector('[data-testid="arsip-kepegawaian"]')).not.toBeNull()
    expect(vi.mocked(lampiranService.list)).toHaveBeenCalledWith(NIP, { id_riwayat: 38, id_entri: NIP })
    expect(vi.mocked(lampiranService.list)).toHaveBeenCalledWith(NIP, { id_riwayat: 37, id_entri: NIP })
    // Super Admin: unggah arsip DU ditahan sampai jenis dipilih.
    const unggah = document.body.querySelector<HTMLButtonElement>(`[data-testid="arsip-38-${NIP}"] [data-testid="arsip-upload"]`)
    expect(unggah?.disabled).toBe(true)
    // Alasan ditahan tampil sebagai teks dan dirujuk aria-describedby.
    const alasan = document.body.querySelector(`[data-testid="arsip-38-${NIP}"] [data-testid="arsip-tahan"]`)
    expect(alasan?.textContent).toContain('Pilih jenis arsip dulu.')
    expect(unggah?.getAttribute('aria-describedby')).toBe(alasan?.id)
    const jenis = document.body.querySelector<HTMLSelectElement>('[data-testid="arsip-du-jenis"] select')
    if (jenis) {
      jenis.value = 'KTP'
      jenis.dispatchEvent(new Event('change'))
    }
    await flushPromises()
    expect(unggah?.disabled).toBe(false)
  })

  it('AC1-14: tombol lama berlabel "Arsip Data Umum" (testid btn-arsip TETAP), tombol baru "Arsip" (pegawai-header-arsip) menuju /arsip/<nip>', async () => {
    const { wrapper } = await mountDetail()
    const lama = wrapper.get('[data-testid="btn-arsip"]')
    expect(lama.text()).toBe('Arsip Data Umum')
    const baru = wrapper.get('[data-testid="pegawai-header-arsip"]')
    expect(baru.text()).toBe('Arsip')
    expect(baru.attributes('href')).toBe(`/arsip/${NIP}`)
    expect(baru.attributes('data-testid')).not.toBe(lama.attributes('data-testid'))
  })

  it.each([Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PEGAWAI, Role.PTT, Role.PPPK])(
    'AC1-14: role %i melihat tombol "Arsip"',
    async (role) => {
      const { wrapper } = await mountDetail(`/pegawai/${NIP}`, role, NIP)
      expect(detail).toHaveBeenCalledWith(NIP)
      expect(wrapper.find('[data-testid="pegawai-header-arsip"]').exists()).toBe(true)
    },
  )

  it('AC1-04: role 8 tidak melihat tombol "Arsip"', async () => {
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.PIMPINAN)
    expect(detail).toHaveBeenCalledWith(NIP)
    expect(wrapper.find('[data-testid="pegawai-header-arsip"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="btn-arsip"]').exists()).toBe(true)
  })

  it('tombol "Arsip" membuka halaman Arsip pegawai itu (navigasi)', async () => {
    const { wrapper, router } = await mountDetail()
    await wrapper.get('[data-testid="pegawai-header-arsip"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('arsip-pegawai')
    expect(router.currentRoute.value.params.nip).toBe(NIP)
  })

  it('Arsip Data Umum: role 4 hanya melihat (tanpa unggah)', async () => {
    const { wrapper } = await mountDetail(`/pegawai/${NIP}`, Role.ADMIN_VIEW_ESELON1)
    await wrapper.get('[data-testid="btn-arsip"]').trigger('click')
    await flushPromises()
    expect(document.body.querySelector('[data-testid="arsip-kepegawaian"] [data-testid="arsip-upload"]')).toBeNull()
  })
})
