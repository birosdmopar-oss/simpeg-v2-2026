/**
 * CR-343 — Beranda mengikuti Figma Opsi 4 (`3164:223786`; putusan Horii 21-12): pegawai dua kolom (kartu Sapaan navy + kartu
 * Presensi hanya-baca di kolom kanan), admin tanpa kartu sapaan (sapaan + `home-role` khusus pembaca layar), ubin berwarna,
 * kartu direktur berhalaman. Kartu "tanpa data" di frame (IPASN, Unit Kerja, Demografi, donut jenis kelamin) tidak dibuat.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/beranda.service', async (asli) => ({
  ...(await asli<typeof import('../services/beranda.service')>()),
  berandaService: { ringkasan: vi.fn(), direktur: vi.fn(), ulangTahun: vi.fn(async () => []), fotoUlangTahun: vi.fn(), ringkasanSkl: vi.fn() },
}))
vi.mock('@/shared/layouts/nav.config', async (asli) => ({ ...(await asli<typeof import('@/shared/layouts/nav.config')>()), ACTIVE_PHASE: 6 }))
vi.mock('@/features/presensi/services/presensi.service', async (asli) => ({
  ...(await asli<typeof import('@/features/presensi/services/presensi.service')>()),
  presensiService: { hariIni: vi.fn(), riwayatSaya: vi.fn(), rekam: vi.fn(), cekLokasi: vi.fn() },
}))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { presensiService } from '@/features/presensi/services/presensi.service'
import type { PresensiHariIni } from '@/features/presensi/types'
import router from '@/router'
import { lupakanSemuaSimpanan } from '@/shared/services/masterOptionsCache'

import { berandaService } from '../services/beranda.service'
import type { RingkasanAdmin, RingkasanPegawai } from '../types'
import HomeView from '../views/HomeView.vue'

const pegawai: RingkasanPegawai = { keluarga: 'pegawai', tanggal: '2026-12-21', prediksi: [], bawahan: { atasan: false, presensi: [], ak: [] }, kelengkapan: [] }
const admin: RingkasanAdmin = {
  keluarga: 'admin', lingkup: { jenis: 'kementerian', id: null }, tampilan_komposisi: 'donut', tanggal: '2026-12-21', total_aktif: 10,
  pengingat: [{ kode: 'pensiun', label: 'Pensiun', jumlah: 1 }], tile: [],
}
const hariIni = (presensi: PresensiHariIni['presensi']): PresensiHariIni => ({
  tanggal_lokal: '2026-12-21', jam_lokal: '07:38:10', zonasi_menit: 0,
  jendela: { masuk: ['06:00:00', '12:30:00'], pulang: ['12:31:00', '23:59:00'] },
  boleh_masuk: presensi === null, boleh_pulang: false, presensi, wajib_geofence: true, lokasi: [],
})
const baris = (tgl: string, masuk: string | null, pulang: string | null) => ({ tgl, jam_masuk: masuk, jam_pulang: pulang, sumber: 1 as const })

async function mountAs(role: RoleCode) {
  setActivePinia(createPinia())
  useAuthStore().user = { username: 'uji', user_level: role } as User
  // MAKE-104: tanpa ini router memanggil auth/me sungguhan dan galatnya bisa muncul setelah test selesai.
  useAuthStore().status = 'authenticated'
  const wrapper = mount(HomeView, { attachTo: document.body, global: { plugins: [router], stubs: { RedesignShell: { template: '<div><slot /></div>' } } } })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  lupakanSemuaSimpanan()
  vi.mocked(berandaService.ringkasan).mockReset().mockResolvedValue(pegawai)
  vi.mocked(berandaService.direktur).mockReset().mockResolvedValue([])
  vi.mocked(presensiService.hariIni).mockReset().mockResolvedValue(hariIni(null))
  vi.mocked(presensiService.riwayatSaya).mockReset().mockResolvedValue({ bulan: '2026-12', items: [], total: 0, page: 1, per_page: 31 })
})
afterEach(() => {
  document.body.innerHTML = ''
})

describe('CR-343 — Beranda pegawai (Opsi 4)', () => {
  it('dua kolom: kanan = kartu Sapaan (teks main + home-role) lalu Presensi; banner/kartu di kolom utama', async () => {
    const wrapper = await mountAs(Role.PEGAWAI)
    const kanan = wrapper.get('[data-testid="beranda-kolom-kanan"]')
    const sapaan = kanan.get('[data-testid="beranda-sapaan"]')
    expect(sapaan.classes()).toContain('bg-brand-primary')
    expect(sapaan.classes()).not.toContain('sr-only')
    expect(sapaan.get('h1').text()).toBe('Selamat datang, uji')
    expect(sapaan.get('[data-testid="home-role"]').text()).toBe('2 — Pegawai / PNS')
    expect(kanan.find('[data-testid="beranda-presensi"]').exists()).toBe(true)
    expect(wrapper.get('[data-testid="beranda-kolom-utama"]').find('[data-testid="beranda-ulang-tahun-ini"]').exists()).toBe(true)
    wrapper.unmount()
  })

  it('kartu Presensi hanya-baca: jam & tanggal server, tombol = TAUTAN "Rekam Masuk", riwayat 5 terbaru; tidak pernah merekam', async () => {
    vi.mocked(presensiService.riwayatSaya).mockResolvedValue({
      bulan: '2026-12', total: 6, page: 1, per_page: 31,
      items: ['2026-12-11', '2026-12-18', '2026-12-14', '2026-12-17', '2026-12-16', '2026-12-15'].map((t) => baris(t, '07:31:00', t === '2026-12-18' ? null : '17:05:00')),
    })
    const wrapper = await mountAs(Role.PTT)
    const kartu = wrapper.get('[data-testid="beranda-presensi"]')
    expect(kartu.get('[data-testid="beranda-presensi-tanggal"]').text()).toBe('Senin, 21 Desember 2026')
    expect(kartu.get('[data-testid="beranda-presensi-jam"]').text()).toContain('07:38')
    const tombol = kartu.get('[data-testid="beranda-presensi-saya"]')
    expect(tombol.element.tagName).toBe('A')
    expect(tombol.attributes('href')).toBe('/presensi')
    expect(tombol.text()).toBe('Rekam Masuk')
    expect(kartu.get('[data-testid="beranda-presensi-keterangan"]').text()).toBe('Presensi masuk hanya dapat direkam pukul 06:00–12:30 waktu setempat.')
    expect(presensiService.riwayatSaya).toHaveBeenCalledWith('2026-12', 1, 31)
    const riwayat = kartu.findAll('[data-testid^="beranda-presensi-riwayat-2026"]')
    expect(riwayat.map((r) => r.attributes('data-testid')?.slice(-10))).toEqual(['2026-12-18', '2026-12-17', '2026-12-16', '2026-12-15', '2026-12-14'])
    expect(riwayat[0]!.text()).toContain('07:31')
    await tombol.trigger('click')
    expect(presensiService.rekam).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('teks tombol ikut status: sudah masuk → "Rekam Pulang"; sudah pulang → "Presensi Saya"', async () => {
    vi.mocked(presensiService.hariIni).mockResolvedValue(hariIni({ jam_masuk: '07:38:00', jam_pulang: null }))
    let wrapper = await mountAs(Role.PPPK)
    expect(wrapper.get('[data-testid="beranda-presensi-saya"]').text()).toBe('Rekam Pulang')
    expect(wrapper.get('[data-testid="beranda-presensi-keterangan"]').text()).toContain('12:31–23:59')
    wrapper.unmount()

    lupakanSemuaSimpanan()
    vi.mocked(presensiService.hariIni).mockResolvedValue(hariIni({ jam_masuk: '07:38:00', jam_pulang: '17:02:00' }))
    wrapper = await mountAs(Role.PPPK)
    expect(wrapper.get('[data-testid="beranda-presensi-saya"]').text()).toBe('Presensi Saya')
    wrapper.unmount()
  })

  it('status presensi gagal dimuat → kartu tetap menautkan ke Presensi Saya, tanpa jam dan riwayat', async () => {
    vi.mocked(presensiService.hariIni).mockRejectedValue(new Error('galat'))
    const wrapper = await mountAs(Role.PEGAWAI)
    expect(wrapper.get('[data-testid="beranda-presensi-saya"]').attributes('href')).toBe('/presensi')
    expect(wrapper.find('[data-testid="beranda-presensi-jam"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="beranda-presensi-riwayat"]').exists()).toBe(false)
    expect(presensiService.riwayatSaya).not.toHaveBeenCalled()
    wrapper.unmount()
  })
})

describe('CR-343 — Beranda admin (Opsi 4)', () => {
  it('tanpa kartu sapaan dan tanpa kartu Presensi; sapaan + home-role tetap ada untuk pembaca layar; ubin pengingat berwarna', async () => {
    vi.mocked(berandaService.ringkasan).mockResolvedValue(admin)
    const wrapper = await mountAs(Role.SUPER_ADMIN)
    const sapaan = wrapper.get('[data-testid="beranda-sapaan"]')
    expect(sapaan.classes()).toContain('sr-only')
    expect(sapaan.text()).toContain('Selamat datang, uji')
    expect(wrapper.get('[data-testid="home-role"]').text()).toBe('1 — Super Admin')
    expect(wrapper.find('[data-testid="beranda-presensi"]').exists()).toBe(false)
    expect(presensiService.hariIni).not.toHaveBeenCalled()
    expect(wrapper.get('[data-testid="beranda-pengingat-pensiun"] article').attributes('data-nada')).toBe('warning')
    wrapper.unmount()
  })

  it('direktur: 3 kartu per halaman, tombol berikutnya/sebelumnya berputar; ≤ 3 direktur tanpa kontrol', async () => {
    vi.mocked(berandaService.ringkasan).mockResolvedValue(admin)
    vi.mocked(berandaService.direktur).mockResolvedValue(['A', 'B', 'C', 'D'].map((n) => ({ nama: n, politeknik: `Poltek ${n}`, masa_kerja: '1 Tahun' })))
    const wrapper = await mountAs(Role.SUPER_ADMIN)
    const kartu = () => wrapper.findAll('[data-testid^="beranda-direktur-"][data-testid$="0"], [data-testid^="beranda-direktur-"][data-testid$="1"], [data-testid^="beranda-direktur-"][data-testid$="2"], [data-testid^="beranda-direktur-"][data-testid$="3"]').map((k) => k.get('[data-kolom="nama"]').text())
    expect(kartu()).toEqual(['A', 'B', 'C'])
    await wrapper.get('[data-testid="beranda-direktur-berikutnya"]').trigger('click')
    expect(kartu()).toEqual(['D'])
    await wrapper.get('[data-testid="beranda-direktur-berikutnya"]').trigger('click')
    expect(kartu()).toEqual(['A', 'B', 'C'])
    await wrapper.get('[data-testid="beranda-direktur-sebelumnya"]').trigger('click')
    expect(kartu()).toEqual(['D'])
    wrapper.unmount()

    lupakanSemuaSimpanan()
    vi.mocked(berandaService.direktur).mockResolvedValue([{ nama: 'A', politeknik: 'P', masa_kerja: '' }])
    const satu = await mountAs(Role.SUPER_ADMIN)
    expect(satu.find('[data-testid="beranda-direktur-kontrol"]').exists()).toBe(false)
    satu.unmount()
  })
})
