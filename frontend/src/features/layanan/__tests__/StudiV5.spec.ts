/**
 * CR-251 (V5 Fase 4, Figma Flow 23–24) — Tugas Belajar / Izin Belajar V5:
 * - daftar: kartu kaca + tab `underline-v5` berangka, filter Status hanya di Monitoring (D-10 b1), state galat/offline,
 *   ⋮ per role, Perpanjangan dari ⋮ daftar langsung membuka dialog (D-14 b2);
 * - detail: Stepper chip (caption dari data server), Keterangan (D-14 b3), Unduh lampiran (UiBarisBerkas), ⋮ kepala per role;
 * - dialog V5 (UiFormDialog): role/label ARIA, Esc menutup, alasan Tolak wajib + penghitung karakter.
 * Service di-mock; bentuk amplop diuji di studi.service.amplop.spec.ts.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { konfirmasiTutup, setujuTutupFormulir } from '@/shared/ui/__tests__/dialogTutup.helpers'

vi.mock('../services/studi.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../services/studi.service')>()
  const layanan = {
    list: vi.fn(),
    opsi: vi.fn(),
    detail: vi.fn(),
    hapus: vi.fn(),
    surat: vi.fn(),
    proses: vi.fn(),
    tambah: vi.fn(),
    ubah: vi.fn(),
    lampiran: vi.fn(),
    tambahPerpanjangan: vi.fn(),
    ubahPerpanjangan: vi.fn(),
    hapusPerpanjangan: vi.fn(),
  }
  return { ...actual, tbService: { ...layanan, jenis: 'tb' }, ibService: { ...layanan, jenis: 'ib' } }
})

vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/features/kepegawaian/services/berkasUnduhan')>()
  return { ...actual, simpanBerkas: vi.fn() }
})

import { Role } from '@/features/auth/types'
import type { ApiError } from '@/lib/axios'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import StudiProsesDialog from '../components/StudiProsesDialog.vue'
import { tbService, type StudiDetail, type StudiItem, type StudiOpsi } from '../services/studi.service'
import { STUDI_CONFIG } from '../studiConfig'
import StudiDetailPage from '../views/StudiDetailPage.vue'
import StudiListPage from '../views/StudiListPage.vue'

const svc = vi.mocked(tbService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const item = (id: number, aksi: Record<string, boolean> = {}, ubah: Partial<StudiItem> = {}): StudiItem => ({
  id,
  nip: '198001012005011001',
  nama: 'Pegawai Uji',
  id_jenjang_pendidikan: 4,
  institusi_pendidikan: 'Universitas Uji',
  jurusan_pendidikan: 'Teknik',
  lokasi_pendidikan: 'Bandung',
  lembaga_yang_mendanai: 'Instansi',
  up: 'Pusat',
  tgl_mulai: '2027-01-01',
  tgl_akhir: '2028-12-31',
  dalam_negeri: 1,
  tembusan: null,
  keterangan: null,
  status: 1,
  label_status: 'Disetujui',
  nada_status: 'success',
  tahap: [],
  aksi: { ubah: false, hapus: false, proses: false, unduh_surat: false, perpanjangan: false, ...aksi },
  sk: { no_sk: null, tgl_sk: null, ds: null, no_ds: null, tgl_ds: null, perihal_ds: null },
  reason_note: null,
  ...ubah,
})

const opsi = (adalahPic: boolean): StudiOpsi =>
  ({ adalah_pic: adalahPic, can_create: true, berkas_wajib: false, slot_berkas: [{ tag: 'file_1', label: 'Surat Keterangan Kampus' }], jenjang_pendidikan: [], up: '' }) as unknown as StudiOpsi

const daftar = (items: StudiItem[], total = items.length) => ({ items, total, page: 1, per_page: 20, mode: 'admin' as const, can_create: false, can_process: false })

const apiError = (status: number, isNetworkError = false): ApiError =>
  ({ status, message: isNetworkError ? 'Tidak dapat terhubung ke server.' : 'Server sedang bermasalah.', errors: null, isNetworkError, original: new Error('x') }) as ApiError

async function mountDaftar(role: number) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/tb', name: 'layanan-tb', component: { render: () => null } })
  router.addRoute({ path: '/layanan/tb/:id', name: 'layanan-tb-detail', component: { render: () => null } })
  await router.push('/layanan/tb')
  await router.isReady()
  const wrapper = mount(StudiListPage, { props: { jenis: 'tb' }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const detail = (aksi: Record<string, boolean> = {}, ubah: Partial<StudiDetail> = {}): StudiDetail => ({
  ...item(1, aksi),
  keterangan: 'Beasiswa penuh',
  tahap: [
    { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-11-02 08:15:00' },
    // CR-255 R1: fixture mengikuti kontrak server — tahap yang menolak 'rejected', Selesai 'done'.
    { kode: 'pic', label: 'Ditolak oleh PIC Uji', state: 'rejected', nama_petugas: 'PIC Uji', waktu: '2026-11-05 10:00:00' },
    { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null, waktu: '2026-11-05 10:00:00' },
  ],
  status_penuh: null,
  lampiran: [{ id_attachment: 31, tag: 'file_1', display_name: 'keterangan-kampus.pdf' }],
  surat: [],
  perpanjangan: [],
  ...ubah,
})

async function mountDetail(role: number, d: StudiDetail) {
  svc.detail.mockResolvedValue(d)
  svc.opsi.mockResolvedValue(opsi(false))
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/tb', name: 'layanan-tb', component: { render: () => null } })
  router.addRoute({ path: '/layanan/tb/:id', name: 'layanan-tb-detail', component: StudiDetailPage })
  await router.push('/layanan/tb/1')
  await router.isReady()
  const wrapper = mount(StudiDetailPage, { props: { jenis: 'tb' }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) if (typeof fn === 'function' && 'mockReset' in fn) (fn as ReturnType<typeof vi.fn>).mockReset()
  useToast().clear()
})

describe('CR-251 daftar TB/IB V5', () => {
  it('kartu kaca berjudul "Daftar Tugas Belajar", tab underline-v5 dengan angka Perlu Persetujuan dari total mode pic', async () => {
    svc.opsi.mockResolvedValue(opsi(true))
    svc.list.mockImplementation(async (query) => (query.mode === 'pic' ? daftar([], 3) : daftar([item(1)])))
    await mountDaftar(Role.SUPER_ADMIN)

    expect(q('[data-testid="tb-page"] h1')).toBeNull()
    expect(q('[data-testid="tb-page"]')?.textContent).toContain('Daftar Tugas Belajar')
    const tabPic = [...document.body.querySelectorAll('[role="tab"]')].find((t) => t.textContent?.includes('Perlu Persetujuan'))
    // Angka tab hanya dirender varian `underline-v5` (aria-label "<label>, n perlu perhatian", CR-245).
    expect(tabPic?.getAttribute('aria-label')).toContain('3')
    expect(svc.list).toHaveBeenCalledWith(expect.objectContaining({ mode: 'pic', per_page: 1 }))
    expect(q('[data-ui="table-toolbar"]')).not.toBeNull()
  })

  it('filter Status hanya di tab Monitoring; memilih status mengirim `status` ke server', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(1)]))
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)

    expect(q('[data-testid="tb-status"]')).not.toBeNull()
    const vm = wrapper.vm as unknown as { $: { setupState: { status: string } } }
    vm.$.setupState.status = '2'
    await flushPromises()
    expect(svc.list).toHaveBeenLastCalledWith(expect.objectContaining({ mode: 'admin', status: '2', page: 1 }))
  })

  it('pegawai (tab Saya): tanpa filter Status dan `status` tidak dikirim', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(1)]))
    await mountDaftar(Role.PEGAWAI)

    expect(q('[data-testid="tb-status"]')).toBeNull()
    expect(svc.list.mock.calls.every(([query]) => !('status' in query))).toBe(true)
  })

  it('galat jaringan: UiStateMessage offline + Coba Lagi memuat ulang', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockRejectedValueOnce(apiError(0, true)).mockResolvedValue(daftar([item(1)]))
    await mountDaftar(Role.PEGAWAI)

    const galat = q('[data-testid="tb-galat"]')!
    expect(galat.getAttribute('data-state')).toBe('offline')
    expect(q('[data-testid="tb-muat-ulang"]')?.textContent).toContain('Coba Lagi')
    q<HTMLButtonElement>('[data-testid="tb-muat-ulang"]')!.click()
    await flushPromises()
    expect(q('[data-testid="tb-galat"]')).toBeNull()
    expect(q('[data-testid="tb-baris-1"]')).not.toBeNull()
  })

  it('galat server: UiStateMessage error + Muat Ulang; kosong memakai UiStateMessage dengan teks main', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockRejectedValueOnce(apiError(500)).mockResolvedValue(daftar([]))
    await mountDaftar(Role.PEGAWAI)

    expect(q('[data-testid="tb-galat"]')?.getAttribute('data-state')).toBe('error')
    expect(q('[data-testid="tb-muat-ulang"]')?.textContent).toContain('Muat Ulang')
    q<HTMLButtonElement>('[data-testid="tb-muat-ulang"]')!.click()
    await flushPromises()
    expect(q('[data-testid="tb-kosong"]')?.textContent).toContain('Belum ada Tugas Belajar.')
  })

  it('R1 F-1: angka Perlu Persetujuan tidak ditimpa total hasil pencarian di tab pic', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    try {
      svc.opsi.mockResolvedValue(opsi(true))
      svc.list.mockImplementation(async (query) => (query.search ? daftar([item(1)], 1) : daftar([item(1), item(2), item(3)], 3)))
      const { wrapper } = await mountDaftar(Role.PEGAWAI)
      const st = (wrapper.vm as unknown as { $: { setupState: { tab: string; search: string } } }).$.setupState
      st.tab = 'pic'
      await flushPromises()
      const tabPic = () => [...document.body.querySelectorAll('[role="tab"]')].find((t) => t.textContent?.includes('Perlu Persetujuan'))
      expect(tabPic()?.getAttribute('aria-label')).toContain('3')

      st.search = 'budi'
      await vi.advanceTimersByTimeAsync(350)
      await flushPromises()
      expect(svc.list).toHaveBeenLastCalledWith(expect.objectContaining({ mode: 'pic', search: 'budi' }))
      expect(tabPic()?.getAttribute('aria-label')).toContain('3')
    } finally {
      vi.useRealTimers()
    }
  })

  it('R1 F-5/F-8: ganti tab dengan Status terisi mereset Status dan hanya mengirim satu request', async () => {
    svc.opsi.mockResolvedValue(opsi(true))
    svc.list.mockResolvedValue(daftar([item(1)]))
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)
    const st = (wrapper.vm as unknown as { $: { setupState: { tab: string; status: string } } }).$.setupState
    st.status = '1'
    await flushPromises()
    svc.list.mockClear()

    st.tab = 'pic'
    await flushPromises()
    expect(st.status).toBe('')
    expect(svc.list).toHaveBeenCalledTimes(1)
    expect(svc.list.mock.calls[0][0]).toEqual(expect.objectContaining({ mode: 'pic', page: 1 }))
    expect('status' in svc.list.mock.calls[0][0]).toBe(false)
  })

  it('⋮ per role mengikuti aksi server: label "Edit" (bukan "Ubah"); Perpanjangan hanya bila aksi.perpanjangan', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(1, { ubah: true, perpanjangan: true, unduh_surat: true, hapus: true }), item(2, { ubah: false })]))
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)

    const a1 = await rowMenuActions(wrapper, 'tb-actions-1')
    expect(a1.map((a) => a.key)).toEqual(['edit', 'detail', 'perpanjangan', 'surat', 'hapus'])
    expect(a1.find((a) => a.key === 'edit')?.label).toBe('Edit')
    expect((await rowMenuActions(wrapper, 'tb-actions-2')).map((a) => a.key)).toEqual(['detail'])
  })

  it('⋮ "Perpanjangan" di daftar langsung membuka dialog perpanjangan (tanpa pindah halaman) lalu menyimpan untuk baris itu', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(5, { perpanjangan: true }, { nama: 'Pegawai Lima' })]))
    svc.tambahPerpanjangan.mockResolvedValue(undefined as never)
    const { wrapper, router } = await mountDaftar(Role.SUPER_ADMIN)

    await selectRowAction(wrapper, 'tb-actions-5', 'perpanjangan')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/layanan/tb')
    const dialog = q('[data-testid="tb-perpanjangan-dialog"]')!
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(dialog.textContent).toContain('Pegawai Lima')

    q<HTMLFormElement>('[data-testid="tb-perpanjangan-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(svc.tambahPerpanjangan).toHaveBeenCalledWith(5, expect.any(Object), expect.any(Object))
    expect(useToast().items.value.map((t) => t.message)).toContain('Perpanjangan disimpan.')
    expect(q('[data-testid="tb-notice"]')).toBeNull()
  })
})

describe('CR-251 detail TB/IB V5', () => {
  it('Stepper chip dengan caption nama/waktu dari server dan label "Ditolak oleh <nama>" dari server', async () => {
    await mountDetail(Role.PEGAWAI, detail())

    const stepper = q('[data-testid="tb-stepper"]')!
    expect(stepper.querySelector('[role="list"]')?.getAttribute('aria-label')).toBe('Tahap layanan')
    expect(stepper.textContent).toContain('Ditolak oleh PIC Uji')
    expect(stepper.textContent).toContain('PIC Uji')
    expect(stepper.textContent).toMatch(/05.*11.*2026|5 Nov/)
    // tahap Diajukan tanpa nama_petugas: FE tidak menyimpulkan nama pemohon.
    const items = [...stepper.querySelectorAll('[role="listitem"]')]
    expect(items[0].textContent).not.toContain('Pegawai Uji')
  })

  it('CR-255: tahap ber-state rejected dari server → chip ditolak dan caption merah; tahap lain tidak berubah', async () => {
    const ditolak = detail({}, {
      tahap: [
        { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: null, waktu: '2026-11-02 08:15:00' },
        { kode: 'pic', label: 'Ditolak oleh PIC Uji', state: 'rejected', nama_petugas: 'PIC Uji', waktu: '2026-11-05 10:00:00' },
        { kode: 'selesai', label: 'Selesai', state: 'done', nama_petugas: null, waktu: '2026-11-05 10:00:00' },
      ],
    })
    await mountDetail(Role.PEGAWAI, ditolak)
    const items = [...q('[data-testid="tb-stepper"]')!.querySelectorAll('[role="listitem"]')]
    expect(items.map((i) => i.getAttribute('data-state'))).toEqual(['done', 'rejected', 'done'])
    expect(items[1]!.textContent).toContain('Ditolak oleh PIC Uji, ditolak')
    expect(items[1]!.querySelector('[data-ui="stepper-caption"]')?.className).toContain('text-danger-strong')
    expect(items[0]!.querySelector('[data-ui="stepper-caption"]')?.className).not.toContain('text-danger-strong')
  })

  it('Data Pengajuan menampilkan Keterangan; Periode tetap tanggal penuh', async () => {
    await mountDetail(Role.PEGAWAI, detail())

    expect(q('[data-testid="tb-keterangan"]')?.textContent).toContain('Beasiswa penuh')
    expect(q('[data-testid="tb-data"]')?.textContent).toContain('01/01/2027 – 31/12/2028')
  })

  it('lampiran sebagai baris berkas dengan format dari ekstensi dan tombol Unduh yang memanggil service', async () => {
    svc.lampiran.mockResolvedValue({ blob: new Blob(['x']), filename: 'a.pdf' } as never)
    await mountDetail(Role.PEGAWAI, detail())

    const baris = q('[data-testid="tb-lampiran-31"]')!
    expect(baris.textContent).toContain('keterangan-kampus.pdf')
    expect(baris.textContent).toContain('PDF')
    const unduh = baris.querySelector<HTMLButtonElement>('button[aria-label^="Unduh"]')!
    unduh.click()
    await flushPromises()
    expect(svc.lampiran).toHaveBeenCalledWith(1, 31, expect.stringContaining('tb-'))
  })

  it('surat ditampilkan sebagai baris berkas; Unduh hanya bila aksi.unduh_surat', async () => {
    await mountDetail(Role.PEGAWAI, detail({ unduh_surat: false }, { surat: [{ id_attachment: 40, jenis: 'tb', display_name: 'sk-tb.pdf' }] }))
    expect(q('[data-testid="tb-surat-40"]')?.textContent).toContain('sk-tb.pdf')
    expect(q('[data-testid="tb-surat-40"] button[aria-label^="Unduh"]')).toBeNull()
  })

  it('R1 F-7/F-8: surat dengan unduh_surat → tombol Unduh mengunduh berkas baris itu (id_attachment) lewat endpoint lampiran', async () => {
    svc.lampiran.mockResolvedValue({ blob: new Blob(['x']), filename: 'sk.pdf' } as never)
    await mountDetail(Role.PEGAWAI, detail({ unduh_surat: true }, { surat: [{ id_attachment: 40, jenis: 'tb', display_name: 'sk-lama.pdf' }, { id_attachment: 41, jenis: 'tb', display_name: 'sk-baru.pdf' }] }))
    q<HTMLButtonElement>('[data-testid="tb-surat-40"] button[aria-label^="Unduh"]')!.click()
    await flushPromises()
    expect(svc.lampiran).toHaveBeenCalledWith(1, 40, 'tb-surat')
    expect(svc.surat).not.toHaveBeenCalled()
  })

  it('R1 teks: judul kartu = nama modul (D-4), kepala memakai pemisah "—"', async () => {
    await mountDetail(Role.PEGAWAI, detail())
    const kartu = q('[data-testid="tb-detail-page"]')!
    expect(kartu.textContent).not.toContain('Detail Tugas Belajar')
    expect(q('[data-testid="tb-detail-kepala"] h2')?.textContent).toBe('Tugas Belajar — Pegawai Uji')
  })

  it('⋮ kepala detail per role: Super Admin (Edit/Perpanjangan/Unduh surat/Hapus), pegawai tanpa aksi selain yang diizinkan server', async () => {
    const sa = await mountDetail(Role.SUPER_ADMIN, detail({ ubah: true, perpanjangan: true, unduh_surat: true, hapus: true }))
    expect((await rowMenuActions(sa, 'tb-detail-actions')).map((a) => a.key)).toEqual(['edit', 'perpanjangan', 'surat', 'hapus'])
    sa.unmount()
    document.body.innerHTML = ''

    const pic = await mountDetail(Role.PEGAWAI, detail({ proses: true }))
    expect((await rowMenuActions(pic, 'tb-detail-actions')).map((a) => a.key)).toEqual(['setujui', 'tolak'])
    await selectRowAction(pic, 'tb-detail-actions', 'tolak')
    await flushPromises()
    expect(q('[data-testid="tb-proses-dialog"]')?.textContent).toContain('Tolak Tugas Belajar')
  })

  it('tombol kepala lama (Ubah/Setujui/Tolak/Unduh surat/Hapus) diganti ⋮', async () => {
    await mountDetail(Role.SUPER_ADMIN, detail({ ubah: true, proses: true, unduh_surat: true, hapus: true }))
    for (const id of ['tb-ubah', 'tb-setujui', 'tb-tolak', 'tb-unduh-surat', 'tb-hapus']) expect(q(`[data-testid="${id}"]`)).toBeNull()
    expect(q('[data-testid="tb-detail-actions"]')?.getAttribute('aria-label')).toBe('Aksi untuk Tugas Belajar Pegawai Uji')
  })
})

describe('CR-266 toast aksi Studi (daftar & detail)', () => {
  const klikYa = async () => {
    ;[...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
    await flushPromises()
  }
  const galatToast = () => useToast().items.value.filter((t) => t.type === 'error')

  it('daftar: hapus sukses → toast success persis; tanpa notice, tanpa galat-muat', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(3, { hapus: true })]))
    svc.hapus.mockResolvedValue(undefined as never)
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)
    await selectRowAction(wrapper, 'tb-actions-3', 'hapus')
    await flushPromises()
    await klikYa()
    expect(svc.hapus).toHaveBeenCalledWith(3)
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Tugas Belajar Pegawai Uji dihapus.']])
    expect(q('[data-testid="tb-notice"]')).toBeNull()
    expect(q('[data-testid="tb-galat"]')).toBeNull()
  })

  it('daftar: hapus gagal → toast error; galat-muat tidak muncul, tabel tetap', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(3, { hapus: true })]))
    svc.hapus.mockRejectedValue(apiError(500))
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)
    await selectRowAction(wrapper, 'tb-actions-3', 'hapus')
    await flushPromises()
    await klikYa()
    expect(galatToast().length).toBe(1)
    expect(galatToast()[0]?.message.length).toBeGreaterThan(0)
    expect(useToast().items.value.some((t) => t.type === 'success')).toBe(false)
    expect(q('[data-testid="tb-galat"]')).toBeNull()
    expect(q('[data-testid="tb-baris-3"]')).not.toBeNull()
  })

  it('daftar: unduh surat gagal → toast error; galat-muat tidak muncul, tabel tetap', async () => {
    svc.opsi.mockResolvedValue(opsi(false))
    svc.list.mockResolvedValue(daftar([item(3, { unduh_surat: true })]))
    svc.surat.mockRejectedValue(apiError(404))
    const { wrapper } = await mountDaftar(Role.SUPER_ADMIN)
    await selectRowAction(wrapper, 'tb-actions-3', 'surat')
    await flushPromises()
    expect(galatToast().length).toBe(1)
    expect(q('[data-testid="tb-galat"]')).toBeNull()
    expect(q('[data-testid="tb-baris-3"]')).not.toBeNull()
  })

  it('detail: unduh lampiran gagal → toast error; galat-muat detail tidak muncul, isi halaman tetap', async () => {
    svc.lampiran.mockRejectedValue(apiError(500))
    await mountDetail(Role.PEGAWAI, detail())
    q<HTMLButtonElement>('[data-testid="tb-lampiran-31"] button[aria-label^="Unduh"]')!.click()
    await flushPromises()
    expect(galatToast().length).toBe(1)
    expect(q('[data-testid="tb-detail-failure"]')).toBeNull()
    expect(q('[data-testid="tb-data"]')).not.toBeNull()
  })

  it('detail: hapus pengajuan gagal → toast error; galat-muat tidak muncul, isi halaman tetap', async () => {
    svc.hapus.mockRejectedValue(apiError(500))
    const wrapper = await mountDetail(Role.SUPER_ADMIN, detail({ hapus: true }))
    await selectRowAction(wrapper, 'tb-detail-actions', 'hapus')
    await flushPromises()
    await klikYa()
    expect(galatToast().length).toBe(1)
    expect(q('[data-testid="tb-detail-failure"]')).toBeNull()
    expect(q('[data-testid="tb-data"]')).not.toBeNull()
  })

  it('detail: hapus perpanjangan sukses → toast success persis; gagal → toast error, isi tetap', async () => {
    const perpan = [{ id: 7, tgl_mulai_perpan: '2029-01-01', tgl_akhir_perpan: '2029-06-30', lampiran: [] }]
    svc.hapusPerpanjangan.mockResolvedValueOnce(undefined as never)
    const wrapper = await mountDetail(Role.SUPER_ADMIN, detail({ perpanjangan: true }, { perpanjangan: perpan }))
    await selectRowAction(wrapper, 'tb-perpan-actions-7', 'hapus')
    await flushPromises()
    await klikYa()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Perpanjangan dihapus.']])
    expect(q('[data-testid="tb-detail-failure"]')).toBeNull()

    useToast().clear()
    svc.hapusPerpanjangan.mockRejectedValueOnce(apiError(500))
    await selectRowAction(wrapper, 'tb-perpan-actions-7', 'hapus')
    await flushPromises()
    await klikYa()
    expect(galatToast().length).toBe(1)
    expect(useToast().items.value.some((t) => t.type === 'success')).toBe(false)
    expect(q('[data-testid="tb-detail-failure"]')).toBeNull()
    expect(q('[data-testid="tb-data"]')).not.toBeNull()
  })
})

describe('CR-251 dialog V5 — keyboard & ARIA', () => {
  it('dialog Tolak: role dialog berlabel judul, alasan wajib (aria-required) dengan penghitung karakter, Esc menutup', async () => {
    const wrapper = mount(StudiProsesDialog, {
      props: { open: true, row: item(1), aksi: 'tolak', cfg: STUDI_CONFIG.tb, service: tbService },
      attachTo: document.body,
    })
    await flushPromises()

    const dialog = q('[role="dialog"]')!
    expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toBe('Tolak Tugas Belajar')
    const alasan = q<HTMLTextAreaElement>('[data-testid="tb-alasan"]')!
    expect(alasan.tagName).toBe('TEXTAREA')
    expect(alasan.getAttribute('aria-required')).toBe('true')
    expect(document.querySelector(`label[for="${alasan.id}"]`)?.textContent).toContain('Alasan Penolakan')
    alasan.value = 'Kuota habis'
    alasan.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(dialog.textContent).toContain('11/255 karakter')

    // CR-295: alasan sudah diisi → Esc meminta konfirmasi dulu; "Tutup" baru menutup.
    dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')).toBeUndefined()
    expect(konfirmasiTutup()).not.toBeNull()
    await setujuTutupFormulir()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('R1 F-8: Esc saat menyimpan tidak menutup dialog (tutup tertahan selama busy)', async () => {
    let selesai: () => void = () => {}
    svc.proses.mockImplementation(() => new Promise<void>((r) => (selesai = r)) as never)
    const wrapper = mount(StudiProsesDialog, {
      props: { open: true, row: item(9), aksi: 'setujui', cfg: STUDI_CONFIG.tb, service: tbService },
      attachTo: document.body,
    })
    await flushPromises()
    q<HTMLFormElement>('#tb-proses-form')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(q<HTMLButtonElement>('[data-testid="tb-proses-simpan"]')!.disabled).toBe(true)

    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')).toBeUndefined()
    selesai()
    await flushPromises()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('tombol Setujui di footer mengirim form lewat atribut form (Enter di isian juga mengirim)', async () => {
    svc.proses.mockResolvedValue(undefined as never)
    mount(StudiProsesDialog, {
      props: { open: true, row: item(9), aksi: 'setujui', cfg: STUDI_CONFIG.tb, service: tbService },
      attachTo: document.body,
    })
    await flushPromises()

    const simpan = q<HTMLButtonElement>('[data-testid="tb-proses-simpan"]')!
    expect(simpan.getAttribute('form')).toBe('tb-proses-form')
    q<HTMLFormElement>('#tb-proses-form')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(svc.proses).toHaveBeenCalledWith(9, expect.objectContaining({ aksi: 'setujui' }), expect.any(Object))
  })
})
