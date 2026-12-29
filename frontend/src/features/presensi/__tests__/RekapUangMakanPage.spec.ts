/**
 * MAKE-051 (PRD 5C §7.5, F5B-6, F5B-20): Rekap Uang Makan — akses role 1/3, tab Instansi Lain hanya role 1 dan hanya
 * memakai Bulan, tabel NIP | Tanggal Absen tanpa nominal, dan catatan perbedaan dengan rekap kehadiran.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { RouterView } from 'vue-router'

vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/rekapKehadiran.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../services/rekapKehadiran.service')>()
  return { ...actual, rekapUangMakanService: { daftar: vi.fn(), perPegawai: vi.fn(), unduh: vi.fn() } }
})

vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/features/kepegawaian/services/berkasUnduhan')>()
  return { ...actual, simpanBerkas: vi.fn() }
})

import { Role } from '@/features/auth/types'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { useToast } from '@/shared/ui'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { REKAP_UANG_MAKAN_ROLES } from '../roles'
import { rekapUangMakanService } from '../services/rekapKehadiran.service'
import { presensiRoutes } from '../routes.presensi'
import RekapUangMakanIlPage from '../views/RekapUangMakanIlPage.vue'
import RekapUangMakanPage from '../views/RekapUangMakanPage.vue'

const svc = vi.mocked(rekapUangMakanService)

async function mountPage(role: number, url = '/presensi/uang-makan', total = 1) {
  loginAs(role as never)
  svc.daftar.mockResolvedValue({ items: [{ nip: '198001012005011001', nama: 'Budi', tgl_absen: '2026-10-05' }], total, page: 1, per_page: 25, bulan: '2026-10', lingkup: {} })
  const router = createShellRouter()
  router.addRoute({ path: '/presensi/uang-makan', name: 'presensi-uang-makan', component: RekapUangMakanPage })
  router.addRoute({ path: '/presensi/uang-makan/il', name: 'presensi-uang-makan-il', component: RekapUangMakanIlPage })
  await router.push(url)
  await router.isReady()
  // Dipasang di bawah RouterView seperti di aplikasi, supaya onBeforeRouteUpdate (penerapan query URL) aktif.
  const wrapper = mount(defineComponent({ render: () => h(RouterView) }), { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

async function pilihTab(wrapper: Awaited<ReturnType<typeof mountPage>>['wrapper'], label: string): Promise<void> {
  await wrapper
    .findAll('[role="tab"]')
    .find((t) => t.text().includes(label))
    ?.trigger('click')
  await flushPromises()
}

afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().clear()
  vi.mocked(simpanBerkas).mockReset()
  svc.daftar.mockReset()
  svc.perPegawai.mockReset()
  svc.unduh.mockReset()
})

describe('akses role', () => {
  it('route dan peran: role 1 dan 3 saja', () => {
    expect(REKAP_UANG_MAKAN_ROLES).toEqual([Role.SUPER_ADMIN, Role.ADMIN_SATKER])
    expect(presensiRoutes.find((r) => r.name === 'presensi-uang-makan')?.meta?.roles).toEqual(REKAP_UANG_MAKAN_ROLES)
  })
})

describe('Pegawai / Instansi Lain (CR-307: rute terpisah, pola Rekap Tukin)', () => {
  it('route IL hanya role 1; header kartu: role 1 melihat Pegawai & Instansi Lain, role 3 tidak', async () => {
    expect(presensiRoutes.find((r) => r.name === 'presensi-uang-makan-il')?.meta?.roles).toEqual([Role.SUPER_ADMIN])
    const { wrapper: admin } = await mountPage(Role.SUPER_ADMIN)
    expect(admin.get('[data-testid="rekap-uang-makan-tab-il"]').text()).toBe('Instansi Lain')
    expect(admin.get('[data-testid="rekap-uang-makan-tab-pegawai"]').attributes('aria-pressed')).toBe('true')
    admin.unmount()

    const { wrapper: satker } = await mountPage(Role.ADMIN_SATKER)
    expect(satker.find('[data-testid="rekap-uang-makan-tab-il"]').exists()).toBe(false)
  })

  it('CR-079: kartu filter tanpa fill; wadah tabel punya bingkai sendiri, catatan di luar bingkai', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const bingkai = wrapper.get('[data-testid="rekap-uang-makan-bingkai"]')
    expect(bingkai.element.children).toHaveLength(1)
    expect(bingkai.element.firstElementChild?.getAttribute('data-testid')).toBe('rekap-uang-makan-wadah')
    expect(bingkai.text()).not.toContain('aturan slip')
  })

  it('tombol Instansi Lain → rute IL: daftar dengan il = true, catatan IL; tombol Pegawai kembali', async () => {
    const { wrapper, router } = await mountPage(Role.SUPER_ADMIN, '/presensi/uang-makan?page=2', 60)
    await wrapper.get('[data-testid="rekap-uang-makan-tab-il"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('presensi-uang-makan-il')
    const terakhir = svc.daftar.mock.calls.at(-1)
    expect(terakhir?.[1]).toBe(true)
    expect(terakhir?.[0].page).toBe(1) // halaman dipasang ulang (setara CR-179: ganti jenis rekap = halaman 1)
    expect(wrapper.find('[data-testid="rekap-uang-makan-il-catatan"]').exists()).toBe(true)
    expect(wrapper.get('[data-testid="rekap-uang-makan-tab-il"]').attributes('aria-pressed')).toBe('true')

    await wrapper.get('[data-testid="rekap-uang-makan-tab-pegawai"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('presensi-uang-makan')
    expect(svc.daftar.mock.calls.at(-1)?.[1]).toBe(false)
  })

  it('rute IL dengan ?page=3 memakai halaman dari URL (penjaga regresi dariUrl)', async () => {
    await mountPage(Role.SUPER_ADMIN, '/presensi/uang-makan/il?page=3', 90)
    expect(svc.daftar.mock.calls.at(-1)?.[0].page).toBe(3)
    expect(svc.daftar.mock.calls.at(-1)?.[1]).toBe(true)
  })
})

describe('tampilan Rincian Harian / Per Pegawai (CR-307)', () => {
  type PerRes = Awaited<ReturnType<typeof svc.perPegawai>>
  const per = (items: PerRes['items'], total = items.length): PerRes => ({ items, total, page: 1, per_page: 25, bulan: '2026-10', lingkup: {} })

  it('Per Pegawai: memanggil perPegawai halaman 1, kolom Nama | NIP | Satuan Kerja | Jumlah Hari; kembali ke harian', async () => {
    svc.perPegawai.mockResolvedValue(per([{ nip: '198001012005011001', nama: 'Budi', satker: 'Pusdatin', jumlah_hari: 4 }]))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '/presensi/uang-makan?page=2', 60)
    expect(svc.daftar.mock.calls.at(-1)?.[0].page).toBe(2)

    await pilihTab(wrapper, 'Per Pegawai')
    expect(svc.perPegawai).toHaveBeenCalledTimes(1)
    expect(svc.perPegawai.mock.calls[0]?.[0].page).toBe(1)
    expect(wrapper.findAll('[data-testid="rekap-uang-makan-tabel"] thead th').map((th) => th.text())).toEqual(['Nama', 'NIP', 'Satuan Kerja', 'Jumlah Hari'])
    const baris = wrapper.get('[data-testid="rekap-uang-makan-pegawai-198001012005011001"]')
    expect(baris.text()).toContain('Budi')
    expect(baris.get('[data-kolom="jumlah-hari"]').text()).toBe('4')

    svc.daftar.mockClear()
    await pilihTab(wrapper, 'Rincian Harian')
    expect(svc.daftar).toHaveBeenCalledTimes(1)
  })

  it('ekspor mengikuti tampilan aktif (tampilan + cari ikut)', async () => {
    svc.perPegawai.mockResolvedValue(per([]))
    svc.unduh.mockResolvedValue({ blob: new Blob(['x']), nama: 'rekap_uang_makan_per_pegawai_0_2026-10.xlsx' })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '/presensi/uang-makan?q=budi')
    expect(svc.daftar.mock.calls.at(-1)?.[0].search).toBe('budi')
    await pilihTab(wrapper, 'Per Pegawai')
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx')
    await flushPromises()
    expect(svc.unduh.mock.calls.at(-1)?.[0]).toMatchObject({ tampilan: 'pegawai', search: 'budi' })
  })

  it('respons tampilan lama yang datang belakangan tidak menimpa tampilan baru; memuat sampai permintaan terbaru selesai', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    let selesaiHarian!: (v: Awaited<ReturnType<typeof svc.daftar>>) => void
    let selesaiPer!: (v: PerRes) => void
    svc.perPegawai.mockImplementationOnce(() => new Promise((r) => (selesaiPer = r)))
    svc.daftar.mockImplementationOnce(() => new Promise((r) => (selesaiHarian = r)))

    await pilihTab(wrapper, 'Per Pegawai')
    await pilihTab(wrapper, 'Rincian Harian')
    expect(wrapper.find('[data-ui="table-skeleton"][aria-busy="true"]').exists()).toBe(true)

    // Respons lama (Per Pegawai) datang belakangan: tidak menimpa dan memuat tetap tampil.
    selesaiPer(per([{ nip: '111', nama: 'A', satker: '', jumlah_hari: 1 }]))
    await flushPromises()
    expect(wrapper.find('[data-testid="rekap-uang-makan-pegawai-111"]').exists()).toBe(false)
    expect(wrapper.find('[data-ui="table-skeleton"][aria-busy="true"]').exists()).toBe(true)

    selesaiHarian({ items: [{ nip: '222', nama: 'B', tgl_absen: '2026-09-03' }], total: 1, page: 1, per_page: 25, bulan: '2026-09', lingkup: {} })
    await flushPromises()
    expect(wrapper.find('[data-testid="rekap-uang-makan-baris-222"]').exists()).toBe(true)
  })
})

describe('tabel uang makan', () => {
  it('kolom NIP | Nama | Tanggal Absen (CR-307 menambah Nama), tanpa kolom nominal; baris menampilkan nama dan tanggal', async () => {
    const { wrapper } = await mountPage(Role.ADMIN_SATKER)
    const kepala = wrapper.findAll('[data-testid="rekap-uang-makan-tabel"] thead th').map((th) => th.text())
    expect(kepala).toEqual(['NIP', 'Nama', 'Tanggal Absen'])
    const baris = wrapper.get('[data-testid="rekap-uang-makan-baris-198001012005011001"]')
    expect(baris.text()).toContain('Budi')
    expect(baris.text()).toContain('5 Oktober 2026')
  })

  it('catatan selisih dengan rekap kehadiran ditampilkan', async () => {
    const { wrapper } = await mountPage(Role.ADMIN_SATKER)
    expect(wrapper.text()).toContain('Rekap kehadiran mengikuti aturan lama')
  })
})

describe('kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type DaftarRes = Awaited<ReturnType<typeof rekapUangMakanService.daftar>>
  const kosong = () => ({ items: [], total: 0, page: 1, per_page: 25, bulan: '2026-10', lingkup: {} }) as unknown as DaftarRes

  async function mountTanpaTunggu() {
    loginAs(Role.SUPER_ADMIN as never)
    const router = createShellRouter()
    router.addRoute({ path: '/presensi/uang-makan', name: 'presensi-uang-makan', component: RekapUangMakanPage })
    await router.push('/presensi/uang-makan')
    await router.isReady()
    return mount(defineComponent({ render: () => h(RouterView) }), { global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    let selesai!: (v: DaftarRes) => void
    svc.daftar.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="rekap-uang-makan-kosong"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="rekap-uang-makan-kosong"]').exists()).toBe(false)
    selesai(kosong())
    await flushPromises()
    expect(w.find('[data-testid="rekap-uang-makan-kosong"]').exists()).toBe(true)
    // CR-279: keadaan kosong lewat UiStateMessage, teks sama.
    expect(w.get('[data-testid="rekap-uang-makan-kosong"] [data-ui="state-message"]').text()).toContain('Tidak ada data untuk filter ini.')
  })

  it('galat muat: tanpa teks kosong', async () => {
    svc.daftar.mockRejectedValue(new Error('x'))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="rekap-uang-makan-kosong"]').exists()).toBe(false)
  })
})

describe('CR-266 unduh uang makan → toast', () => {
  it('sukses → toast success "Berkas … diunduh." persis; tanpa notice lama', async () => {
    svc.unduh.mockResolvedValue({ blob: new Blob(['x']), nama: 'uang_makan_2026-10.xlsx' })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Berkas uang_makan_2026-10.xlsx diunduh.']])
    expect(wrapper.find('[data-testid="rekap-uang-makan-notice"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="rekap-uang-makan-failure"]').exists()).toBe(false)
  })

  it('gagal → toast error (pesan server 4xx); galat-muat tidak muncul, tabel tetap', async () => {
    svc.unduh.mockRejectedValue({ status: 422, message: 'Bulan belum tersedia.', errors: null, isNetworkError: false, original: {} })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', 'Bulan belum tersedia.']])
    expect(simpanBerkas).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="rekap-uang-makan-failure"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="rekap-uang-makan-tabel"]').exists()).toBe(true)
  })
})

describe('CR-279: tampilan V5 (Figma Fase 5 G-02)', () => {
  it('satu kartu kaca "Rekap Uang Makan": Ekspor di header; tab, filter, tabel berkepala V5, dan catatan di dalam kartu', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const panel = wrapper.get('[data-testid="rekap-uang-makan-panel"]')
    expect(panel.attributes('data-glass')).toBe('true')
    expect(panel.get('header h2').text()).toBe('Rekap Uang Makan')
    expect(wrapper.get('[data-testid="rekap-uang-makan-page"] h1').classes()).toContain('sr-only')
    expect(panel.find('header [data-testid="rekap-uang-makan-ekspor"]').exists()).toBe(true)
    // CR-307: pemilih Pegawai / Instansi Lain pindah ke header kartu (tombol), pilihan tampilan di dalam kartu.
    expect(panel.find('header [data-testid="rekap-uang-makan-tab-il"]').exists()).toBe(true)
    expect(panel.find('[data-testid="rekap-uang-makan-tampilan"]').exists()).toBe(true)
    expect(panel.find('[data-testid="filter-laporan"]').exists()).toBe(true)
    expect(panel.get('[data-testid="rekap-uang-makan-tabel"] th').classes()).toEqual(expect.arrayContaining(['col-sticky-kiri', '!bg-slate-50']))
    expect(panel.text()).toContain('Pegawai yang dibuat setelah awal bulan')
  })
})
