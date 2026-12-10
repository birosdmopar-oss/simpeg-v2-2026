/**
 * CR-241: Detail Review (`/notifikasi/butuh-approval/:jenis/:id`) dan Detail History hanya-baca
 * (`/notifikasi/histori-approval/:jenis/:id`) — `GET notifikasi/approval/{jenis}/{id}`, bentuk datar sejajar CR-242.
 * Cakupan pindahan dari dialog antrean CR-240: Setujui kirim `versi` + toast + antrean dimuat ulang; Tolak wajib alasan;
 * 409/404 → toast berpesan server + muat ulang halaman.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { Role, type RoleCode } from '@/features/auth/types'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import DetailApprovalPage from '../views/DetailApprovalPage.vue'

const get = vi.mocked(api.get)
const post = vi.mocked(api.post)
const stub = { render: () => h('div') }
const RING = { notifikasi_belum_dibaca: 0, butuh_approval: 3, akses_approval: true, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }
const galat = (status: number | null, message: string, errors: Record<string, string[]> | null = null) => ({ status, message, errors, isNetworkError: status === null, original: new Error(message) })

const BIODATA = (o: Record<string, unknown> = {}) => ({
  id: 'biodata:9',
  id_baris: 9,
  jenis: 'biodata',
  kelompok: 'biodata',
  label_jenis: 'Perubahan Biodata',
  ringkasan: 'No. HP',
  status: 0,
  status_label: 'Menunggu',
  tanggal_pengajuan: '2026-12-08T03:00:00Z',
  tanggal_diproses: null,
  reason_note: null,
  approver: null,
  nip: '198001012005011001',
  nama: 'Dr. Budi, S.E.',
  satker: 'Pusdatin',
  milik_sendiri: true,
  versi: '2026-12-08 10:00:00',
  nilai_diajukan: [{ field: 'no_hp', label: 'No. HP', nilai: '0822', nilai_tampil: '0822' }],
  perubahan: [
    { field: 'no_hp', label: 'No. HP', lama: '0811', baru: '0822', lama_tampil: '0811', baru_tampil: '0822' },
    { field: 'id_agama', label: 'Agama', lama: 1, baru: 2, lama_tampil: 'Islam', baru_tampil: 'Kristen' },
  ],
  berkas: [{ label: 'Foto', nama_berkas: 'Foto.jpg', format: 'jpg', url_unduh: '/notifikasi/approval/biodata/9/berkas/foto' }],
  tahap: [
    { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: 'Budi', waktu: '2026-12-08T03:00:00Z' },
    { kode: 'keputusan', label: 'Menunggu Keputusan', state: 'current', nama_petugas: null, waktu: null },
  ],
  aksi: { proses: true },
  tautan: { api_proses: '/biodata/pengajuan/9/process', fe_sumber: '/pegawai/198001012005011001' },
  ...o,
})

const RIWAYAT_FINAL = (o: Record<string, unknown> = {}) =>
  BIODATA({
    id: 'pendidikan:123',
    id_baris: 123,
    jenis: 'pendidikan',
    kelompok: 'riwayat',
    label_jenis: 'Pendidikan',
    status: 1,
    status_label: 'Disetujui',
    tanggal_diproses: '2026-12-09T02:00:00Z',
    reason_note: 'Dokumen lengkap.',
    approver: { nama: 'Dra. Admin, M.Si.' },
    milik_sendiri: false,
    perubahan: null,
    nilai_diajukan: [
      { field: 'institusi', label: 'Institusi', nilai: 'UI', nilai_tampil: 'Universitas Indonesia' },
      { field: 'tgl_lulus', label: 'Tanggal Lulus', nilai: '2001-06-30', nilai_tampil: null },
      { field: 'kosong', label: 'Catatan', nilai: null, nilai_tampil: null },
    ],
    berkas: [{ label: 'Ijazah', nama_berkas: 'ijazah.pdf', format: 'pdf', url_unduh: '/notifikasi/approval/pendidikan/123/berkas/lampiran-5' }],
    tahap: [
      { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: 'Budi', waktu: '2026-12-08T03:00:00Z' },
      { kode: 'keputusan', label: 'Disetujui', state: 'done', nama_petugas: 'Dra. Admin, M.Si.', waktu: '2026-12-09T02:00:00Z' },
    ],
    aksi: { proses: false },
    tautan: { api_proses: '/pegawai/198001012005011001/riwayat/pendidikan/123/process', fe_sumber: null },
    ...o,
  })

let detailJawab: unknown = BIODATA()
let detailGalat: unknown[] = []

beforeEach(() => {
  resetRingkasanNotifikasi()
  useToast().clear()
  detailJawab = BIODATA()
  detailGalat = []
  get.mockReset().mockImplementation(async (path: string) => {
    if (path === '/notifikasi/ringkasan') return { data: RING } as never
    if (path.startsWith('/notifikasi/approval/')) {
      const g = detailGalat.shift()
      if (g) throw g
      return { data: detailJawab } as never
    }
    return { data: {} } as never
  })
  post.mockReset().mockResolvedValue({ data: {} } as never)
})
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

async function pasang(path: string, role: RoleCode = Role.SUPER_ADMIN) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/notifikasi/butuh-approval', name: 'notifikasi-butuh-approval', component: stub })
  router.addRoute({ path: '/notifikasi/histori-approval', name: 'notifikasi-histori-approval', component: stub })
  router.addRoute({ path: '/notifikasi/butuh-approval/:jenis/:id', name: 'notifikasi-detail-review', component: stub, meta: { mode: 'review' } })
  router.addRoute({ path: '/notifikasi/histori-approval/:jenis/:id', name: 'notifikasi-detail-histori', component: stub, meta: { mode: 'histori' } })
  await router.push(path)
  const wrapper = mount(DetailApprovalPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const pesanToast = () => useToast().items.value.map((t) => t.message)
const REVIEW = '/notifikasi/butuh-approval/biodata/9'

describe('Detail Review — isi', () => {
  it('memanggil endpoint seragam; informasi, penanda Pengajuan Sendiri, stepper chip, Sekarang ↔ Diajukan, berkas', async () => {
    const { wrapper } = await pasang(REVIEW)
    expect(get).toHaveBeenCalledWith('/notifikasi/approval/biodata/9')
    expect(wrapper.get('[data-testid="detail-approval-page"]').attributes('data-mode')).toBe('review')
    expect(wrapper.get('[data-testid="detail-approval-judul"]').text()).toBe('Perubahan Biodata')
    expect(wrapper.get('[data-testid="detail-approval-sendiri"]').text()).toBe('Pengajuan Sendiri')
    expect(wrapper.get('[data-testid="detail-approval-status"]').text()).toBe('Menunggu')

    const info = wrapper.get('[data-testid="detail-approval-info-list"]')
    expect(info.findAll('dt').map((d) => d.text())).toEqual(['Pengaju', 'NIP', 'Satuan Kerja', 'Jenis Data', 'Tanggal Pengajuan', 'Tanggal Keputusan', 'Approver'])
    expect(info.get('[data-testid="detail-approval-info-list-pengaju"] dd').text()).toBe('Dr. Budi, S.E.')
    expect(info.get('[data-testid="detail-approval-info-list-satker"] dd').text()).toBe('Pusdatin')
    expect(info.get('[data-testid="detail-approval-info-list-tgl-keputusan"] dd').text()).toBe('—')
    expect(info.get('[data-testid="detail-approval-info-list-approver"] dd').text()).toBe('—')

    const stepper = wrapper.get('[data-testid="detail-approval-tahap"] [role="list"]')
    expect(stepper.attributes('aria-label')).toBe('Tahap pengajuan')
    expect(stepper.findAll('[role="listitem"]')).toHaveLength(2)
    expect(stepper.find('[aria-current="step"]').text()).toContain('Menunggu Keputusan')

    const tabel = wrapper.get('[data-testid="perubahan-approval"]')
    expect(tabel.findAll('thead th').map((t) => t.text())).toEqual(['Kolom', 'Sekarang', 'Diajukan'])
    expect(tabel.get('[data-kolom="id_agama"]').text()).toContain('Islam')
    expect(tabel.get('[data-kolom="id_agama"]').text()).toContain('Kristen')
    expect(wrapper.get('[data-testid="detail-approval-berkas-0-nama"]').text()).toBe('Foto.jpg')
    expect(wrapper.find('[data-testid="detail-approval-hasil"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="detail-approval-tolak"]').text()).toBe('Tolak')
    expect(wrapper.get('[data-testid="detail-approval-setujui"]').text()).toBe('Setujui')
  })

  it('bukan milik sendiri → tanpa penanda; riwayat (perubahan null) → tabel Kolom · Diajukan dengan teks tampil', async () => {
    detailJawab = RIWAYAT_FINAL({ status: 0, status_label: 'Menunggu', aksi: { proses: true }, approver: null, reason_note: null, tanggal_diproses: null })
    const { wrapper } = await pasang('/notifikasi/butuh-approval/pendidikan/123')
    expect(wrapper.find('[data-testid="detail-approval-sendiri"]').exists()).toBe(false)
    const tabel = wrapper.get('[data-testid="perubahan-approval"]')
    expect(tabel.findAll('thead th').map((t) => t.text())).toEqual(['Kolom', 'Diajukan'])
    expect(tabel.get('[data-kolom="institusi"]').text()).toContain('Universitas Indonesia')
    expect(tabel.get('[data-kolom="tgl_lulus"]').text()).toContain('30 Juni 2001')
    expect(tabel.get('[data-kolom="kosong"]').text()).toContain('—')
  })

  it('aksi.proses false → tanpa tombol Tolak/Setujui', async () => {
    detailJawab = BIODATA({ aksi: { proses: false } })
    const { wrapper } = await pasang(REVIEW)
    expect(wrapper.find('[data-testid="detail-approval-setujui"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="detail-approval-tolak"]').exists()).toBe(false)
  })

  it('pengajuan sudah final di mode review → alert hasil, tanpa tombol aksi', async () => {
    detailJawab = RIWAYAT_FINAL()
    const { wrapper } = await pasang('/notifikasi/butuh-approval/pendidikan/123')
    expect(wrapper.get('[data-testid="detail-approval-hasil"]').text()).toContain('Pengajuan disetujui')
    expect(wrapper.find('[data-testid="detail-approval-setujui"]').exists()).toBe(false)
  })

  it('tautan sumber hanya bila fe_sumber ada dan aman; null atau URL absolut → disembunyikan', async () => {
    const { wrapper, router } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-sumber"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/pegawai/198001012005011001')

    detailJawab = BIODATA({ tautan: { api_proses: '/biodata/pengajuan/9/process', fe_sumber: null } })
    expect((await pasang(REVIEW)).wrapper.find('[data-testid="detail-approval-sumber"]').exists()).toBe(false)
    detailJawab = BIODATA({ tautan: { api_proses: '/biodata/pengajuan/9/process', fe_sumber: 'https://jahat.example/x' } })
    expect((await pasang(REVIEW)).wrapper.find('[data-testid="detail-approval-sumber"]').exists()).toBe(false)
  })
})

describe('Detail Review — Setujui / Tolak', () => {
  it('Setujui → POST ke tautan.api_proses dengan versi; toast teks main; ringkasan dimuat ulang; kembali ke antrean dengan filter', async () => {
    const { wrapper, router } = await pasang(`${REVIEW}?jenis=biodata&search=Budi`)
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    expect(q('[data-testid="approval-dialog"]')?.getAttribute('data-mode')).toBe('setujui')
    const ringkasanAwal = get.mock.calls.filter((c) => c[0] === '/notifikasi/ringkasan').length
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(post).toHaveBeenCalledWith('/biodata/pengajuan/9/process', { aksi: 'setujui', reason_note: '', versi: '2026-12-08 10:00:00' }))
    await vi.waitFor(() => expect(pesanToast()).toContain('Pengajuan perubahan data umum disetujui.'))
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/notifikasi/butuh-approval?jenis=biodata&search=Budi'))
    expect(get.mock.calls.filter((c) => c[0] === '/notifikasi/ringkasan').length).toBeGreaterThan(ringkasanAwal)
  })

  it('Setujui dengan alasan opsional ikut terkirim; riwayat memakai teks "Data … disetujui."', async () => {
    detailJawab = RIWAYAT_FINAL({ status: 0, status_label: 'Menunggu', aksi: { proses: true }, tautan: { api_proses: 'pegawai/198001012005011001/riwayat/pendidikan/123/process', fe_sumber: null } })
    const { wrapper } = await pasang('/notifikasi/butuh-approval/pendidikan/123')
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    const ta = q<HTMLTextAreaElement>('[data-testid="approval-reason"]')!
    ta.value = 'Sudah sesuai'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    // api_proses tanpa "/" di depan (CR-240) dinormalkan.
    await vi.waitFor(() =>
      expect(post).toHaveBeenCalledWith('/pegawai/198001012005011001/riwayat/pendidikan/123/process', { aksi: 'setujui', reason_note: 'Sudah sesuai', versi: '2026-12-08 10:00:00' }),
    )
    await vi.waitFor(() => expect(pesanToast()).toContain('Data Pendidikan disetujui.'))
  })

  it('Tolak → alasan wajib (tanpa POST); dengan alasan terkirim dan toast ditolak', async () => {
    const { wrapper } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-tolak"]').trigger('click')
    await flushPromises()
    expect(q('[data-testid="approval-dialog"]')?.getAttribute('data-mode')).toBe('tolak')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
    expect(q('[data-testid="approval-reason-error"]')).not.toBeNull()
    expect(post).not.toHaveBeenCalled()

    const ta = q<HTMLTextAreaElement>('[data-testid="approval-reason"]')!
    ta.value = 'Foto buram'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(post).toHaveBeenCalledWith('/biodata/pengajuan/9/process', { aksi: 'tolak', reason_note: 'Foto buram', versi: '2026-12-08 10:00:00' }))
    await vi.waitFor(() => expect(pesanToast()).toContain('Pengajuan perubahan data umum ditolak.'))
  })

  it('usulan (Karpeg) memakai teks "Usulan disetujui."', async () => {
    detailJawab = BIODATA({ id: 'karpeg:4', jenis: 'karpeg', kelompok: 'karpeg', label_jenis: 'KARPEG', perubahan: null })
    const { wrapper } = await pasang('/notifikasi/butuh-approval/karpeg/4')
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(pesanToast()).toContain('Usulan disetujui.'))
  })

  it('409 → toast berpesan server, dialog ditutup, halaman dimuat ulang (hasil final tampil)', async () => {
    post.mockRejectedValue(galat(409, 'Pengajuan sudah diproses admin lain.'))
    const { wrapper, router } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    detailJawab = BIODATA({ status: 1, status_label: 'Disetujui', aksi: { proses: false }, perubahan: null })
    const awal = get.mock.calls.filter((c) => String(c[0]).startsWith('/notifikasi/approval/')).length
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(pesanToast()).toContain('Pengajuan sudah diproses admin lain.'))
    await vi.waitFor(() => expect(get.mock.calls.filter((c) => String(c[0]).startsWith('/notifikasi/approval/')).length).toBe(awal + 1))
    await vi.waitFor(() => expect(wrapper.find('[data-testid="detail-approval-hasil"]').exists()).toBe(true))
    expect(q('[data-testid="approval-dialog"]')).toBeNull()
    expect(router.currentRoute.value.path).toBe(REVIEW)
    // F-2: tombol pemicu dialog sudah hilang → fokus dipindah ke judul (bukan body).
    await vi.waitFor(() => expect(document.activeElement).toBe(wrapper.get('[data-testid="detail-approval-judul"]').element))
  })

  it('404 saat proses (ditarik) → toast + muat ulang → state "tidak ditemukan"', async () => {
    post.mockRejectedValue(galat(404, 'Pengajuan tidak ditemukan.'))
    const { wrapper } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-tolak"]').trigger('click')
    await flushPromises()
    const ta = q<HTMLTextAreaElement>('[data-testid="approval-reason"]')!
    ta.value = 'x'
    ta.dispatchEvent(new Event('input'))
    detailGalat = [galat(404, 'Tidak ada.')]
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(pesanToast()).toContain('Pengajuan tidak ditemukan.'))
    await vi.waitFor(() => expect(wrapper.find('[data-testid="detail-approval-galat"]').exists()).toBe(true))
  })

  it('galat 422/umum → ditampilkan di dialog, dialog tetap terbuka', async () => {
    post.mockRejectedValue(galat(422, 'Data tidak valid.', { reason_note: ['Alasan terlalu panjang.'] }))
    const { wrapper } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(q('[data-testid="approval-error"]')?.textContent).toContain('Alasan terlalu panjang.'))
    expect(q('[data-testid="approval-dialog"]')).not.toBeNull()
  })
})

describe('Detail Review — Kembali (F-3)', () => {
  it('entri sebelumnya Detail Review jenis lain → ke antrean (bukan router.back ke detail lain)', async () => {
    const { wrapper, router } = await pasang('/notifikasi/butuh-approval/alamat/5')
    await router.push('/notifikasi/butuh-approval/biodata/9')
    await flushPromises()
    await wrapper.get('[data-testid="detail-approval-kembali"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('notifikasi-butuh-approval')
  })

  it('entri sebelumnya antrean (dengan filter) → kembali ke antrean yang sama', async () => {
    const { wrapper, router } = await pasang('/notifikasi/butuh-approval?jenis=biodata&page=2')
    await router.push('/notifikasi/butuh-approval/biodata/9?jenis=biodata&page=2')
    await flushPromises()
    await wrapper.get('[data-testid="detail-approval-kembali"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/notifikasi/butuh-approval?jenis=biodata&page=2'))
  })
})

describe('Detail History — hanya-baca', () => {
  it('Disetujui: alert hijau + alasan, approver, tanggal keputusan, Diajukan saja, tanpa tombol aksi', async () => {
    detailJawab = RIWAYAT_FINAL()
    const { wrapper } = await pasang('/notifikasi/histori-approval/pendidikan/123')
    expect(wrapper.get('[data-testid="detail-approval-page"]').attributes('data-mode')).toBe('histori')
    expect(wrapper.get('[data-testid="detail-approval-hasil"]').text()).toContain('Pengajuan disetujui')
    expect(wrapper.get('[data-testid="detail-approval-alasan"]').text()).toBe('Dokumen lengkap.')
    expect(wrapper.get('[data-testid="detail-approval-info-list-approver"] dd').text()).toBe('Dra. Admin, M.Si.')
    expect(wrapper.get('[data-testid="detail-approval-info-list-tgl-keputusan"] dd').text()).not.toBe('—')
    expect(wrapper.get('[data-testid="perubahan-approval"]').findAll('thead th').map((t) => t.text())).toEqual(['Kolom', 'Diajukan'])
    expect(wrapper.find('[data-testid="detail-approval-setujui"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="detail-approval-tolak"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="detail-approval-sumber"]').exists()).toBe(false)
  })

  it('Ditolak: alert merah + alasan; tahap rejected ditandai di stepper; tombol aksi tak muncul walau aksi.proses true', async () => {
    detailJawab = RIWAYAT_FINAL({
      status: 2,
      status_label: 'Ditolak',
      reason_note: 'Ijazah tidak terbaca.',
      aksi: { proses: true },
      tahap: [
        { kode: 'diajukan', label: 'Diajukan', state: 'done', nama_petugas: 'Budi', waktu: '2026-12-08T03:00:00Z' },
        { kode: 'keputusan', label: 'Ditolak oleh Dra. Admin', state: 'rejected', nama_petugas: 'Dra. Admin', waktu: '2026-12-09T02:00:00Z' },
      ],
    })
    const { wrapper } = await pasang('/notifikasi/histori-approval/pendidikan/123')
    expect(wrapper.get('[data-testid="detail-approval-hasil"]').text()).toContain('Pengajuan ditolak')
    expect(wrapper.get('[data-testid="detail-approval-alasan"]').text()).toBe('Ijazah tidak terbaca.')
    expect(wrapper.get('[data-testid="detail-approval-tahap"]').text()).toContain('Ditolak oleh Dra. Admin')
    expect(wrapper.find('[data-testid="detail-approval-setujui"]').exists()).toBe(false)
  })

  it('"Kembali ke History Approval" → daftar histori; judul/breadcrumb Detail Pengajuan', async () => {
    detailJawab = RIWAYAT_FINAL()
    const { wrapper, router } = await pasang('/notifikasi/histori-approval/pendidikan/123')
    expect(wrapper.text()).toContain('Detail Pengajuan')
    expect(wrapper.get('[data-testid="detail-approval-kembali"]').text()).toBe('Kembali ke History Approval')
    await wrapper.get('[data-testid="detail-approval-kembali"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('notifikasi-histori-approval')
  })
})

describe('Detail — galat dan berkas', () => {
  it('404 → "di luar lingkup Anda", tanpa Muat Ulang; Kembali ke Butuh Approval', async () => {
    detailGalat = [galat(404, 'Tidak ditemukan.')]
    const { wrapper, router } = await pasang(`${REVIEW}?jenis=biodata`)
    const g = wrapper.get('[data-testid="detail-approval-galat"]')
    expect(g.text()).toContain('Pengajuan tidak ditemukan atau di luar lingkup Anda.')
    expect(wrapper.find('[data-testid="detail-approval-muat-ulang"]').exists()).toBe(false)
    await wrapper.get('[data-testid="detail-approval-kembali-galat"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi/butuh-approval?jenis=biodata')
  })

  it('galat server → Muat Ulang memuat ulang; jaringan terputus → offline + Coba Lagi', async () => {
    detailGalat = [galat(500, 'Server sibuk.')]
    const { wrapper } = await pasang(REVIEW)
    expect(wrapper.get('[data-testid="detail-approval-galat"]').attributes('data-state')).toBe('error')
    await wrapper.get('[data-testid="detail-approval-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="detail-approval-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="detail-approval-judul"]').exists()).toBe(true)

    detailGalat = [galat(null, 'Offline')]
    const lagi = await pasang(REVIEW)
    expect(lagi.wrapper.get('[data-testid="detail-approval-galat"]').attributes('data-state')).toBe('offline')
    expect(lagi.wrapper.get('[data-testid="detail-approval-muat-ulang"]').text()).toBe('Coba Lagi')
  })

  it('Unduh memakai url_unduh berlingkup proses; 403 → toast "di luar lingkup Anda"', async () => {
    const unduh = vi.spyOn(notifikasiService, 'unduhBerkasApproval').mockRejectedValue(galat(403, 'Forbidden'))
    const { wrapper } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-berkas-0-unduh"]').trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(unduh).toHaveBeenCalledWith(expect.objectContaining({ url_unduh: '/notifikasi/approval/biodata/9/berkas/foto', format: 'jpg' }))
    expect(pesanToast()).toContain('Berkas tidak dapat diunduh dari lingkup Anda.')
    unduh.mockRestore()
  })

  it('F-4: biodata Menunggu dengan perubahan [] → jatuh ke nilai_diajukan (Kolom · Diajukan)', async () => {
    detailJawab = BIODATA({ perubahan: [] })
    const { wrapper } = await pasang(REVIEW)
    const tabel = wrapper.get('[data-testid="perubahan-approval"]')
    expect(tabel.findAll('thead th').map((t) => t.text())).toEqual(['Kolom', 'Diajukan'])
    expect(tabel.get('[data-kolom="no_hp"]').text()).toContain('0822')
  })

  it('F-9: nama null → subjek dialog tanpa ekor " — "', async () => {
    detailJawab = BIODATA({ nama: null })
    const { wrapper } = await pasang(REVIEW)
    await wrapper.get('[data-testid="detail-approval-setujui"]').trigger('click')
    await flushPromises()
    const dialog = q('[data-testid="approval-dialog"]')!
    expect(dialog.textContent).toContain('Perubahan Biodata')
    expect(dialog.textContent).not.toMatch(/Perubahan Biodata\s*—/)
  })

  it('berkas berlabel tanpa ekstensi → meta format dari server', async () => {
    detailJawab = BIODATA({ berkas: [{ label: 'Ijazah', nama_berkas: 'Ijazah', format: 'pdf', url_unduh: '/notifikasi/approval/biodata/9/berkas/lampiran-1' }] })
    const { wrapper } = await pasang(REVIEW)
    expect(wrapper.get('[data-testid="detail-approval-berkas-0-meta"]').text()).toBe('PDF')
  })

  it('BE nyata: nilai kolom berkas = penanda {ada, format}; approver {nama: null}; nama null → tanpa "[object Object]"', async () => {
    detailJawab = RIWAYAT_FINAL({
      nama: null,
      approver: { nama: null },
      nilai_diajukan: [
        { field: 'file_1', label: 'Berkas 1', nilai: { ada: true, format: 'pdf' }, nilai_tampil: null },
        { field: 'file_2', label: 'Berkas 2', nilai: { ada: false, format: null }, nilai_tampil: null },
        { field: 'file_3', label: 'Berkas 3', nilai: { ada: true, format: null }, nilai_tampil: null },
      ],
    })
    const { wrapper } = await pasang('/notifikasi/histori-approval/pendidikan/123')
    const tabel = wrapper.get('[data-testid="perubahan-approval"]')
    expect(tabel.get('[data-kolom="file_1"]').text()).toContain('Ada berkas (PDF)')
    expect(tabel.get('[data-kolom="file_2"]').text()).toContain('Tidak ada berkas')
    expect(tabel.get('[data-kolom="file_3"]').text()).toContain('Ada berkas')
    expect(tabel.text()).not.toContain('[object Object]')
    expect(wrapper.get('[data-testid="detail-approval-info-list-approver"] dd').text()).toBe('—')
    expect(wrapper.get('[data-testid="detail-approval-info-list-pengaju"] dd').text()).toBe('—')
  })

  it('berkas dengan url_unduh tidak aman tidak ditampilkan', async () => {
    detailJawab = BIODATA({ berkas: [{ label: 'X', nama_berkas: 'x.pdf', format: 'pdf', url_unduh: '//jahat.example/x' }] })
    const { wrapper } = await pasang(REVIEW)
    expect(wrapper.find('[data-testid="detail-approval-berkas"]').exists()).toBe(false)
  })
})

describe('normalisasi detail', () => {
  it('state tahap tak dikenal → todo; status di luar 0–3 → 0; aksi tanpa proses → false', async () => {
    const { normalisasiDetailApproval } = await import('../services/notifikasi.service')
    const d = normalisasiDetailApproval({ status: 9, tahap: [{ kode: 'a', label: 'A', state: 'aneh' }, { kode: 'b', label: 'B', state: 'rejected' }], aksi: {}, tautan: {} })
    expect(d.status).toBe(0)
    expect(d.tahap.map((t) => t.state)).toEqual(['todo', 'rejected'])
    expect(d.aksi.proses).toBe(false)
    expect(d.tautan).toEqual({ api_proses: null, fe_sumber: null })
    expect(d.perubahan).toBeNull()
  })
})
