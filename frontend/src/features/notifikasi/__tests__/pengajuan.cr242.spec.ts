/**
 * CR-242 FE History Pengajuan pegawai: tab di halaman Notifikasi (role 2/6/7), filter jenis/status/cari + URL, aksi tombol
 * ikon "Lihat detail", state V5; Detail Pengajuan (perubahan biodata, nilai diajukan, berkas, alasan, tandai dibaca, 404);
 * panel lonceng (dimuat saat dibuka, tandai semua dibaca, klik item, lihat semua; role 1/3 tetap pindah halaman).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { Role, type RoleCode } from '@/features/auth/types'
import { api } from '@/lib/axios'
import AppTopbar from '@/shared/layouts/AppTopbar.vue'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import LoncengPengajuanPanel from '../components/LoncengPengajuanPanel.vue'
import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import DetailPengajuanPage from '../views/DetailPengajuanPage.vue'
import NotifikasiPage from '../views/NotifikasiPage.vue'

const get = vi.mocked(api.get)
const post = vi.mocked(api.post)
const stub = { render: () => h('div') }
const RING = { notifikasi_belum_dibaca: 1, butuh_approval: 0, akses_approval: false, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }

const ITEM = (o: Record<string, unknown> = {}) => ({
  id: 'seminar:12',
  jenis: 'seminar',
  kelompok: 'riwayat',
  label_jenis: 'Kursus / Seminar',
  ringkasan: '(SEMINAR) Contoh Seminar',
  status: 2,
  status_label: 'Ditolak',
  tanggal_pengajuan: '2026-11-30T02:12:00Z',
  tanggal_diproses: '2026-12-01T03:00:00Z',
  reason_note: 'Sertifikat tidak terbaca.',
  dibaca: false,
  url_fe: '/notifikasi/pengajuan/seminar/12',
  ...o,
})
const DAFTAR = (items = [ITEM(), ITEM({ id: 'biodata:5', jenis: 'biodata', kelompok: 'biodata', label_jenis: 'Data Umum', ringkasan: 'Kontak', status: 0, status_label: 'Menunggu', tanggal_diproses: null, reason_note: null, dibaca: null, url_fe: '/notifikasi/pengajuan/biodata/5' })]) => ({
  items,
  total: items.length,
  page: 1,
  per_page: 10,
  jumlah_per_status: { menunggu: 1, disetujui: 0, ditolak: 1 },
})

let daftarJawab: unknown = DAFTAR()
let detailJawab: unknown = null
let detailGalat: unknown = null

function jawab(path: string): unknown {
  if (path === '/notifikasi/ringkasan') return RING
  if (path === '/notifikasi/pengajuan') return daftarJawab
  if (path === '/notifikasi') return { items: [], total: 0, belum_dibaca: 0, page: 1, per_page: 20 }
  if (path.startsWith('/notifikasi/pengajuan/')) return detailJawab
  return {}
}

beforeEach(() => {
  resetRingkasanNotifikasi()
  daftarJawab = DAFTAR()
  detailJawab = null
  detailGalat = null
  get.mockReset().mockImplementation(async (path: string) => {
    if (path.startsWith('/notifikasi/pengajuan/') && detailGalat) throw detailGalat
    return { data: jawab(path) } as never
  })
  post.mockReset().mockResolvedValue({ data: { diubah: 1 } } as never)
})
afterEach(() => {
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

async function pasang(komponen: object, role: RoleCode, path: string) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/notifikasi', name: 'notifikasi', component: stub })
  router.addRoute({ path: '/notifikasi/pengajuan/:jenis/:id', name: 'notifikasi-detail-pengajuan', component: stub })
  await router.push(path)
  const wrapper = mount(komponen, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const panggilanPengajuan = () => get.mock.calls.filter((c) => c[0] === '/notifikasi/pengajuan')

describe('Tab History Pengajuan di halaman Notifikasi (CR-242)', () => {
  it.each([Role.PEGAWAI, Role.PTT, Role.PPPK])('role %s: tab Notifikasi | History Pengajuan; bawaan tab Notifikasi', async (role) => {
    const { wrapper } = await pasang(NotifikasiPage, role, '/notifikasi')
    const tabs = wrapper.get('[data-testid="notifikasi-tabs"]').findAll('[role="tab"]')
    expect(tabs.map((t) => t.text())).toEqual(['Notifikasi', 'History Pengajuan'])
    expect(tabs[0].attributes('aria-selected')).toBe('true')
    expect(wrapper.find('[data-testid="history-pengajuan"]').exists()).toBe(false)
    expect(panggilanPengajuan()).toHaveLength(0)
  })

  it('role 3: tanpa tab (daftar notifikasi saja), ?tab=pengajuan diabaikan', async () => {
    const { wrapper } = await pasang(NotifikasiPage, Role.ADMIN_SATKER, '/notifikasi?tab=pengajuan')
    expect(wrapper.find('[data-testid="notifikasi-tabs"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="history-pengajuan"]').exists()).toBe(false)
  })

  it('?tab=pengajuan: kolom, badge status server, alasan tolak, tombol ikon Lihat detail → url_fe', async () => {
    const { wrapper, router } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    expect(get).toHaveBeenCalledWith('/notifikasi/pengajuan', { params: { page: 1, per_page: 10 } })
    const th = wrapper.findAll('[data-testid="pengajuan-table"] th').map((t) => t.text())
    expect(th).toEqual(['Jenis Pengajuan', 'Data yang Diajukan', 'Tanggal Pengajuan', 'Status', 'Tanggal Diproses', 'Aksi'])
    const baris = wrapper.get('[data-testid="pengajuan-row-seminar-12"]')
    expect(baris.text()).toContain('Kursus / Seminar')
    expect(baris.text()).toContain('(SEMINAR) Contoh Seminar')
    expect(baris.text()).toContain('Ditolak')
    expect(baris.get('[data-testid="pengajuan-alasan-seminar-12"]').text()).toBe('Alasan: Sertifikat tidak terbaca.')
    const menunggu = wrapper.get('[data-testid="pengajuan-row-biodata-5"]')
    expect(menunggu.findAll('td')[4].text()).toBe('—')
    const tombol = wrapper.get('[data-testid="pengajuan-detail-seminar-12"]')
    expect(tombol.attributes('aria-label')).toBe('Lihat detail Kursus / Seminar')
    await tombol.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi/pengajuan/seminar/12')
  })

  it('tab jenis (pill) + status + cari menulis URL dan memanggil API dengan filter; role 6 tanpa tab kartu', async () => {
    const { wrapper, router } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    const jenis = wrapper.get('[aria-label="Jenis pengajuan"]').findAll('[role="tab"]').map((t) => t.text())
    expect(jenis).toEqual(['Semua', 'Biodata', 'Riwayat', 'Kartu Pegawai', 'Karis/Karsu'])
    await wrapper.get('[aria-label="Jenis pengajuan"]').findAll('[role="tab"]')[4].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toMatchObject({ tab: 'pengajuan', jenis: 'kariskarsu' })
    expect(panggilanPengajuan().at(-1)).toEqual(['/notifikasi/pengajuan', { params: { jenis: 'kariskarsu', page: 1, per_page: 10 } }])
    await router.replace({ query: { ...router.currentRoute.value.query, status: 'ditolak', q: 'seminar' } })
    await flushPromises()
    expect(panggilanPengajuan().at(-1)).toEqual(['/notifikasi/pengajuan', { params: { jenis: 'kariskarsu', status: 'ditolak', q: 'seminar', page: 1, per_page: 10 } }])

    const ptt = await pasang(NotifikasiPage, Role.PTT, '/notifikasi?tab=pengajuan&jenis=karpeg')
    const jenisPtt = ptt.wrapper.get('[aria-label="Jenis pengajuan"]').findAll('[role="tab"]').map((t) => t.text())
    expect(jenisPtt).toEqual(['Semua', 'Biodata', 'Riwayat'])
    // jenis kartu di URL diabaikan untuk role 6 (server 422)
    expect(panggilanPengajuan().at(-1)).toEqual(['/notifikasi/pengajuan', { params: { page: 1, per_page: 10 } }])
  })

  it('opsi Status memuat angka jumlah_per_status', async () => {
    const { wrapper } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    await wrapper.get('[data-testid="pengajuan-filter-status"] [role="combobox"]').trigger('click')
    await flushPromises()
    const opsi = Array.from(document.querySelectorAll('[role="option"]')).map((o) => o.textContent?.trim())
    expect(opsi).toEqual(expect.arrayContaining(['Menunggu (1)', 'Disetujui (0)', 'Ditolak (1)']))
  })

  it('kosong → UiStateMessage; galat jaringan → "Coba Lagi" memuat ulang', async () => {
    daftarJawab = DAFTAR([])
    const kosong = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    expect(kosong.wrapper.find('[data-testid="pengajuan-empty"]').exists()).toBe(true)

    get.mockImplementation(async (path: string) => {
      if (path === '/notifikasi/pengajuan') throw { isNetworkError: true, original: {}, message: '', status: null }
      return { data: jawab(path) } as never
    })
    const { wrapper } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    const g = wrapper.get('[data-testid="pengajuan-galat"]')
    expect(g.attributes('data-state')).toBe('offline')
    daftarJawab = DAFTAR()
    get.mockImplementation(async (path: string) => ({ data: jawab(path) }) as never)
    await wrapper.get('[data-testid="pengajuan-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="pengajuan-row-seminar-12"]').exists()).toBe(true)
  })
})

describe('Detail Pengajuan (CR-242)', () => {
  const DETAIL_RIWAYAT = {
    ...ITEM(),
    approver: { nama: 'Admin Contoh' },
    nilai_diajukan: [
      { field: 'nama_seminar', label: 'Nama Seminar', nilai: 'Contoh Seminar' },
      { field: 'tgl_mulai', label: 'Tanggal Mulai', nilai: '2026-11-03' },
      { field: 'kosong', label: 'Keterangan', nilai: null },
    ],
    perubahan: null,
    berkas: [{ label: 'Sertifikat', nama_berkas: 'sertifikat.pdf', url_unduh: '/pegawai/1/lampiran/9/unduh' }],
    url_kelola_data: '/pegawai/1?tab=seminar',
  }

  it('riwayat Ditolak: judul + badge, Alert alasan, info (approver), nilai diajukan berformat, berkas, tombol; menandai dibaca', async () => {
    detailJawab = DETAIL_RIWAYAT
    const { wrapper, router } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/12')
    expect(get).toHaveBeenCalledWith('/notifikasi/pengajuan/seminar/12')
    expect(wrapper.get('[data-testid="detail-pengajuan-judul"]').text()).toBe('Kursus / Seminar')
    expect(wrapper.get('[data-testid="detail-pengajuan-status"]').text()).toBe('Ditolak')
    expect(wrapper.get('[data-testid="detail-pengajuan-alasan"]').text()).toContain('Sertifikat tidak terbaca.')
    expect(wrapper.get('[data-testid="detail-pengajuan-approver"]').text()).toBe('Admin Contoh')
    const nilai = wrapper.get('[data-testid="detail-pengajuan-nilai"]')
    expect(nilai.get('[data-kolom="tgl_mulai"]').text()).toContain('3 November 2026')
    expect(nilai.get('[data-kolom="kosong"]').text()).toContain('—')
    expect(wrapper.get('[data-testid="detail-pengajuan-berkas-0-nama"]').text()).toBe('sertifikat.pdf')
    expect(wrapper.get('[data-testid="detail-pengajuan-berkas-0-unduh"]').attributes('aria-label')).toBe('Unduh sertifikat.pdf')
    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { ids: ['seminar:12'] })
    await wrapper.get('[data-testid="detail-pengajuan-kelola"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/pegawai/1?tab=seminar')
  })

  it('biodata Menunggu: tabel perubahan Sekarang ↔ Diajukan; dibaca null → tidak memanggil baca; Tanggal Diproses "—"', async () => {
    detailJawab = {
      ...ITEM({ id: 'biodata:5', jenis: 'biodata', label_jenis: 'Data Umum', status: 0, status_label: 'Menunggu', tanggal_diproses: null, reason_note: null, dibaca: null }),
      approver: null,
      nilai_diajukan: [{ field: 'email', label: 'Email', nilai: 'baru@contoh.go.id' }],
      perubahan: [{ field: 'email', label: 'Email', lama: 'lama@contoh.go.id', baru: 'baru@contoh.go.id' }],
      berkas: [],
      url_kelola_data: '/pegawai/1',
    }
    const { wrapper } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/biodata/5')
    const tabel = wrapper.get('[data-testid="perubahan-biodata"]')
    expect(tabel.text()).toContain('lama@contoh.go.id')
    expect(tabel.text()).toContain('baru@contoh.go.id')
    expect(wrapper.find('[data-testid="detail-pengajuan-nilai"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="detail-pengajuan-alasan"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="detail-pengajuan-tgl-proses"]').text()).toBe('—')
    expect(wrapper.get('[data-testid="detail-pengajuan-approver"]').text()).toBe('—')
    expect(wrapper.find('[data-testid="detail-pengajuan-berkas"]').exists()).toBe(false)
    expect(post).not.toHaveBeenCalled()
  })

  it('404: pesan server tanpa Muat Ulang, tombol Kembali ke History → tab pengajuan', async () => {
    detailGalat = { isNetworkError: false, original: {}, message: 'Pengajuan tidak ditemukan.', status: 404 }
    const { wrapper, router } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/99')
    const g = wrapper.get('[data-testid="detail-pengajuan-galat"]')
    expect(g.text()).toContain('Pengajuan tidak ditemukan.')
    expect(wrapper.find('[data-testid="detail-pengajuan-muat-ulang"]').exists()).toBe(false)
    await wrapper.findAll('button').find((b) => b.text() === 'Kembali ke History')!.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi?tab=pengajuan')
  })

  it('F-1: nilai_tampil tanggal Y-m-d dari BE tetap diformat; teks tampil lain dipakai apa adanya', async () => {
    detailJawab = {
      ...DETAIL_RIWAYAT,
      nilai_diajukan: [
        { field: 'tgl_lahir', label: 'Tanggal Lahir', nilai: '2001-06-30', nilai_tampil: '2001-06-30' },
        { field: 'id_agama', label: 'Agama', nilai: 2, nilai_tampil: 'Kristen' },
      ],
    }
    const { wrapper } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/12')
    const nilai = wrapper.get('[data-testid="detail-pengajuan-nilai"]')
    expect(nilai.get('[data-kolom="tgl_lahir"]').text()).toContain('30 Juni 2001')
    expect(nilai.get('[data-kolom="tgl_lahir"]').text()).not.toContain('2001-06-30')
    expect(nilai.get('[data-kolom="id_agama"]').text()).toContain('Kristen')
  })

  it('Unduh berkas memakai url_unduh relatif api/v1', async () => {
    detailJawab = DETAIL_RIWAYAT
    const unduh = vi.spyOn(notifikasiService, 'unduhBerkasPengajuan').mockResolvedValue({ blob: new Blob(['x']), nama: 'sertifikat.pdf' })
    const createUrl = vi.fn(() => 'blob:x')
    Object.assign(URL, { createObjectURL: createUrl, revokeObjectURL: vi.fn() })
    const { wrapper } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/12')
    await wrapper.get('[data-testid="detail-pengajuan-berkas-0-unduh"]').trigger('keydown', { key: 'Enter' })
    await flushPromises()
    // Normalisasi menambah `format` (aditif CR-241); selebihnya tepat sama (F-11).
    expect(unduh).toHaveBeenCalledWith({ ...DETAIL_RIWAYAT.berkas[0], format: null })
    unduh.mockRestore()
  })
})

describe('Panel lonceng pegawai (CR-242)', () => {
  const Host = defineComponent({
    components: { AppTopbar, LoncengPengajuanPanel },
    data: () => ({ open: false }),
    template: `<AppTopbar v-model:panel-open="open" :unread="2"><template #panel><LoncengPengajuanPanel v-if="open" @tutup="open = false" /></template></AppTopbar>`,
  })

  it('pengajuan dimuat hanya saat panel dibuka (per_page 5); lonceng aria-expanded; titik belum dibaca', async () => {
    const { wrapper } = await pasang(Host, Role.PEGAWAI, '/')
    expect(panggilanPengajuan()).toHaveLength(0)
    const bell = wrapper.get('[data-testid="topbar-bell"]')
    expect(bell.attributes('aria-label')).toBe('Notifikasi, 2 perlu perhatian')
    await bell.trigger('click')
    await flushPromises()
    expect(bell.attributes('aria-expanded')).toBe('true')
    expect(get).toHaveBeenCalledWith('/notifikasi/pengajuan', { params: { per_page: 5 } })
    const item = document.querySelector('[data-testid="lonceng-item-seminar-12"]') as HTMLElement
    expect(item.getAttribute('data-dibaca')).toBe('false')
    expect(item.textContent).toContain('Alasan: Sertifikat tidak terbaca.')
    expect(item.querySelector('[data-ui="titik-dibaca"]')?.className).toContain('bg-brand-tertiary')
  })

  it('Tandai semua dibaca → POST baca semua; klik item → Detail dan panel tertutup; Lihat semua → tab History', async () => {
    const { wrapper, router } = await pasang(Host, Role.PEGAWAI, '/')
    await wrapper.get('[data-testid="topbar-bell"]').trigger('click')
    await flushPromises()
    ;(document.querySelector('[data-testid="lonceng-baca-semua"]') as HTMLButtonElement).click()
    await flushPromises()
    // R1 F-1: hanya item panel yang belum dibaca (bukan `semua`)
    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { ids: ['seminar:12'] })
    expect(post).not.toHaveBeenCalledWith('/notifikasi/baca', { semua: true })
    expect(panggilanPengajuan().length).toBeGreaterThanOrEqual(2) // panel dimuat ulang
    ;(document.querySelector('[data-testid="lonceng-item-seminar-12"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi/pengajuan/seminar/12')
    expect(document.querySelector('[data-testid="lonceng-panel"]')).toBeNull()

    await wrapper.get('[data-testid="topbar-bell"]').trigger('click')
    await flushPromises()
    ;(document.querySelector('[data-testid="lonceng-lihat-semua"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/notifikasi?tab=pengajuan')
  })

  it('Esc menutup panel dan fokus kembali ke lonceng', async () => {
    const { wrapper } = await pasang(Host, Role.PEGAWAI, '/')
    const bell = wrapper.get('[data-testid="topbar-bell"]')
    ;(bell.element as HTMLElement).focus()
    await bell.trigger('click')
    await flushPromises()
    const panel = document.querySelector('[data-testid="topbar-bell-panel"]') as HTMLElement
    expect(panel.getAttribute('role')).toBe('dialog')
    ;(document.activeElement ?? panel).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.querySelector('[data-testid="topbar-bell-panel"]')).toBeNull()
    expect(document.activeElement).toBe(bell.element)
  })

  it('tanpa slot panel (role 1/3): klik lonceng memancarkan open-notifikasi seperti dulu', async () => {
    const w = mount(AppTopbar, { props: { unread: 0 } })
    await w.get('[data-testid="topbar-bell"]').trigger('click')
    expect(w.emitted('open-notifikasi')).toHaveLength(1)
    expect(w.get('[data-testid="topbar-bell"]').attributes('aria-haspopup')).toBeUndefined()
  })
})

describe('CR-242 R1 perbaikan review', () => {
  it('F-2: kotak cari dibatasi 100 karakter (batas q server)', async () => {
    const { wrapper } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    const input = wrapper.get('input[data-testid="pengajuan-cari"]').element as HTMLInputElement
    input.value = 'x'.repeat(150)
    input.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(input.value).toHaveLength(100)
  })

  it.each([
    ['2.5', 2],
    ['abc', 1],
    ['-3', 1],
    ['0', 1],
    ['3', 3],
  ])('F-3: ?page=%s → page %i ke API', async (nilai, hasil) => {
    daftarJawab = { ...DAFTAR(), total: 100 }
    await pasang(NotifikasiPage, Role.PEGAWAI, `/notifikasi?tab=pengajuan&page=${nilai}`)
    expect(panggilanPengajuan().at(-1)).toEqual(['/notifikasi/pengajuan', { params: { page: hasil, per_page: 10 } }])
  })

  it('F-4: url_fe tidak aman → tombol Lihat detail tidak tampil (daftar) dan item panel nonaktif', async () => {
    daftarJawab = DAFTAR([
      ITEM({ id: 'seminar:1', url_fe: 'https://contoh.invalid/x' }),
      ITEM({ id: 'seminar:2', url_fe: '//contoh.invalid/x' }),
      ITEM({ id: 'seminar:3', url_fe: 'javascript:alert(1)' }),
      ITEM({ id: 'seminar:4', url_fe: '/notifikasi/pengajuan/seminar/4' }),
    ])
    const { wrapper } = await pasang(NotifikasiPage, Role.PEGAWAI, '/notifikasi?tab=pengajuan')
    for (const n of [1, 2, 3]) expect(wrapper.find(`[data-testid="pengajuan-detail-seminar-${n}"]`).exists()).toBe(false)
    expect(wrapper.find('[data-testid="pengajuan-detail-seminar-4"]').exists()).toBe(true)

    const panel = await pasang(LoncengPengajuanPanel, Role.PEGAWAI, '/')
    expect(panel.wrapper.get('[data-testid="lonceng-item-seminar-1"]').attributes('disabled')).toBeDefined()
    await panel.wrapper.get('[data-testid="lonceng-item-seminar-1"]').trigger('click')
    expect(panel.wrapper.emitted('tutup')).toBeUndefined()
    expect(panel.wrapper.get('[data-testid="lonceng-item-seminar-4"]').attributes('disabled')).toBeUndefined()
  })

  it('F-4: Detail — berkas dan Kelola Data dengan URL tidak aman diabaikan; unduh URL absolut ditolak service', async () => {
    detailJawab = {
      ...ITEM(),
      approver: null,
      nilai_diajukan: [],
      perubahan: null,
      berkas: [
        { label: 'A', nama_berkas: 'luar.pdf', url_unduh: 'https://contoh.invalid/a.pdf' },
        { label: 'B', nama_berkas: 'dalam.pdf', url_unduh: '/pegawai/1/lampiran/2/unduh' },
      ],
      url_kelola_data: '//contoh.invalid/kelola',
    }
    const { wrapper } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/12')
    const nama = wrapper.findAll('[data-testid$="-nama"]').map((n) => n.text())
    expect(nama).toEqual(['dalam.pdf'])
    expect(wrapper.find('[data-testid="detail-pengajuan-kelola"]').exists()).toBe(false)
    await expect(notifikasiService.unduhBerkasPengajuan({ label: 'A', nama_berkas: 'a.pdf', url_unduh: 'https://contoh.invalid/a.pdf' })).rejects.toThrow()
    expect(get).not.toHaveBeenCalledWith('https://contoh.invalid/a.pdf', expect.anything())
  })

  it('F-6: Detail dibaca=true tidak memanggil POST baca', async () => {
    detailJawab = { ...ITEM({ status: 1, status_label: 'Disetujui', reason_note: null, dibaca: true }), approver: { nama: 'Admin Contoh' }, nilai_diajukan: [], perubahan: null, berkas: [], url_kelola_data: '/pegawai/1' }
    await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/seminar/12')
    expect(post).not.toHaveBeenCalled()
  })

  it('F-7: perubahan bernilai angka/boolean dikonversi ke teks (tanpa cast)', async () => {
    detailJawab = {
      ...ITEM({ id: 'biodata:5', jenis: 'biodata', status: 0, status_label: 'Menunggu', dibaca: null, reason_note: null }),
      approver: null,
      nilai_diajukan: [],
      perubahan: [
        { field: 'no_hp', label: 'No. HP', lama: 812, baru: 813 },
        { field: 'email', label: 'Email', lama: null, baru: '' },
      ],
      berkas: [],
      url_kelola_data: '/pegawai/1',
    }
    const { wrapper } = await pasang(DetailPengajuanPage, Role.PEGAWAI, '/notifikasi/pengajuan/biodata/5')
    const hp = wrapper.get('[data-kolom="no_hp"]').findAll('td').map((t) => t.text())
    expect(hp.slice(1)).toEqual(['812', '813'])
    const email = wrapper.get('[data-kolom="email"]').findAll('td').map((t) => t.text())
    expect(email.slice(1)).toEqual(['—', '—'])
  })
})

describe('pathAman / teksNilai (CR-242 R1)', () => {
  it('hanya path relatif diawali satu "/"', async () => {
    const { pathAman, teksNilai } = await import('../pengajuan')
    expect(pathAman('/notifikasi/pengajuan/seminar/1')).toBe('/notifikasi/pengajuan/seminar/1')
    expect(pathAman('/pegawai/1?tab=seminar')).toBe('/pegawai/1?tab=seminar')
    for (const buruk of ['https://x.invalid/a', 'http://x', '//x.invalid', '/\\x.invalid', 'javascript:alert(1)', 'relatif/tanpa-garis', '', null, undefined]) {
      expect(pathAman(buruk as string | null | undefined)).toBeNull()
    }
    expect(teksNilai(0)).toBe('0')
    expect(teksNilai(false)).toBe('false')
    expect(teksNilai('')).toBeNull()
    expect(teksNilai(null)).toBeNull()
  })
})

describe('Panel lonceng R1 F-1 (putusan Horii: hanya pengajuan di panel)', () => {
  it('ids = hanya item panel belum dibaca; Menunggu (dibaca null) dan yang sudah dibaca tidak ikut', async () => {
    daftarJawab = DAFTAR([
      ITEM({ id: 'seminar:1', dibaca: false }),
      ITEM({ id: 'pendidikan:2', jenis: 'pendidikan', status: 1, status_label: 'Disetujui', reason_note: null, dibaca: false }),
      ITEM({ id: 'seminar:3', dibaca: true }),
      ITEM({ id: 'alamat:4', status: 0, status_label: 'Menunggu', dibaca: null }),
    ])
    const { wrapper } = await pasang(LoncengPengajuanPanel, Role.PEGAWAI, '/')
    const tombol = wrapper.get('[data-testid="lonceng-baca-semua"]')
    expect(tombol.attributes('disabled')).toBeUndefined()
    await tombol.trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledTimes(1)
    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { ids: ['seminar:1', 'pendidikan:2'] })
  })

  it('tombol nonaktif bila semua item panel sudah dibaca (atau Menunggu), walau ada notifikasi lain belum dibaca', async () => {
    daftarJawab = DAFTAR([ITEM({ id: 'seminar:3', dibaca: true }), ITEM({ id: 'alamat:4', status: 0, status_label: 'Menunggu', dibaca: null })])
    const { wrapper } = await pasang(LoncengPengajuanPanel, Role.PEGAWAI, '/')
    const tombol = wrapper.get('[data-testid="lonceng-baca-semua"]')
    expect(tombol.attributes('disabled')).toBeDefined()
    await tombol.trigger('click')
    expect(post).not.toHaveBeenCalled()
  })
})
