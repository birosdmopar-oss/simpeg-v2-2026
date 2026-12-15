/**
 * CR-309 — urut kolom mandiri di setiap bagian Data Riwayat: jenis nilai (tanggal ISO, angka berformat, golongan/ruang,
 * teks), kosong selalu di akhir, siklus klik naik → turun → urutan bawaan server, pencarian + paginasi tetap, dan urutan
 * satu bagian tidak memengaruhi bagian lain.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { tabs: vi.fn(), list: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn(), unduhKolomBerkas: vi.fn(), pratinjau: vi.fn() } }
})
vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn().mockResolvedValue([]), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type User } from '@/features/auth/types'

import alamat from '../riwayat/jenis/alamat'
import kgb from '../riwayat/jenis/kgb'
import kp from '../riwayat/jenis/kp'
import pendidikan from '../riwayat/jenis/pendidikan'
import { RIWAYAT_REGISTRY } from '../riwayat/registry'
import type { RiwayatJenisConfig } from '../riwayat/riwayat.config'
import RiwayatListSection from '../riwayat/RiwayatListSection.vue'
import { riwayatService } from '../riwayat/riwayat.service'
import { arahBerikut, bacaAngka, peringkatGolongan, urutkanBaris, type JenisUrut } from '../riwayat/riwayatUrut'
import type { RiwayatRow } from '../types'

import { descriptor, NIP } from './fixtures'

const svc = vi.mocked(riwayatService)

const akun = { id_pengguna: 1, nip: null, username: 'akun', name: 'Akun Uji', email: null, user_level: Role.SUPER_ADMIN, id_unit: null, id_satker: null, status: '1', last_login_at: null, created_at: null, updated_at: null } as User

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  useAuthStore().setSession(akun)
  for (const fn of Object.values(svc)) fn.mockReset()
})

/** Baris per jenis: `list` dibalas menurut slug jenis supaya dua bagian bisa dipasang bersama. */
function balas(perJenis: Record<string, RiwayatRow[]>): void {
  svc.list.mockImplementation(async (_nip: string, jenis: string) => perJenis[jenis] ?? [])
}

async function pasang(config: RiwayatJenisConfig) {
  const wrapper = mount(RiwayatListSection, { props: { nip: NIP, config, descriptor: descriptor(config.jenis, config.title) }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

type Pembungkus = Awaited<ReturnType<typeof pasang>>
const idBaris = (w: { findAll: Pembungkus['findAll'] }) => w.findAll('[data-testid^="riwayat-row-"]').map((r) => Number(r.attributes('data-testid')!.replace('riwayat-row-', '')))
const klik = (w: { get: Pembungkus['get'] }, kolom: string) => w.get(`[data-testid="riwayat-sort-${kolom}"]`).trigger('click')
const ariaSort = (w: { get: Pembungkus['get'] }, kolom: string) => w.get(`[data-testid="riwayat-sort-${kolom}"]`).element.closest('th')?.getAttribute('aria-sort')

describe('riwayatUrut — fungsi murni', () => {
  const urut = (jenis: JenisUrut, nilai: unknown[], arah: 'ascending' | 'descending' = 'ascending') =>
    urutkanBaris(nilai.map((v) => ({ v })), { jenis, mentah: (b) => b.v, tampil: (b) => String(b.v ?? '') }, arah).map((b) => b.v)

  it('siklus klik: naik → turun → urutan server (null) → naik', () => {
    expect(arahBerikut(null)).toBe('ascending')
    expect(arahBerikut('ascending')).toBe('descending')
    expect(arahBerikut('descending')).toBeNull()
  })

  it('golongan/ruang: I/a < … < IV/e (bukan urutan abjad)', () => {
    expect(peringkatGolongan('I/a')).toBe(0)
    expect(peringkatGolongan('IV/e')).toBe(19)
    expect(peringkatGolongan(' iii / B ')).toBe(11)
    expect(peringkatGolongan('IX')).toBeNull()
    expect(urut('golongan', ['IV/a', 'II/c', 'III/d', 'I/b', 'III/a', 'IV/e'])).toEqual(['I/b', 'II/c', 'III/a', 'III/d', 'IV/a', 'IV/e'])
    expect(urut('golongan', ['IV/a', 'II/c', 'III/d'], 'descending')).toEqual(['IV/a', 'III/d', 'II/c'])
  })

  it('golongan yang tidak terbaca (mis. PPPK) sesudah golongan PNS, kosong paling akhir — naik maupun turun', () => {
    expect(urut('golongan', ['IX', null, 'III/a', 'V', '', 'II/a'])).toEqual(['II/a', 'III/a', 'IX', 'V', null, ''])
    expect(urut('golongan', ['IX', null, 'III/a', 'V', 'II/a'], 'descending')).toEqual(['III/a', 'II/a', 'V', 'IX', null])
  })

  it('angka: nilai mentah, berformat Indonesia, desimal koma/titik; bukan urutan teks', () => {
    expect(bacaAngka('4.500.000')).toBe(4500000)
    expect(bacaAngka('1.234,5')).toBe(1234.5)
    expect(bacaAngka('85,5')).toBe(85.5)
    expect(bacaAngka('85.5')).toBe(85.5)
    expect(bacaAngka('Rp 3.000.000')).toBe(3000000)
    expect(bacaAngka(12)).toBe(12)
    expect(bacaAngka('Baik')).toBeNull()
    expect(urut('number', ['10', '9', '100', '2.500', '85,5'])).toEqual(['9', '10', '85,5', '100', '2.500'])
    expect(urut('number', [3, null, 20, '', 100], 'descending')).toEqual([100, 20, 3, null, ''])
  })

  it('tanggal: dari nilai ISO; teks: localeCompare id tanpa peka huruf besar; kosong di akhir', () => {
    expect(urut('date', ['2019-12-31', '2005-01-02', null, '2012-08-30 00:00:00'])).toEqual(['2005-01-02', '2012-08-30 00:00:00', '2019-12-31', null])
    expect(urut('text', ['beta', 'Alfa', '', 'gamma', 'alfa 10', 'alfa 9'])).toEqual(['Alfa', 'alfa 9', 'alfa 10', 'beta', 'gamma', ''])
    expect(urut('text', ['beta', 'Alfa', '', 'gamma'], 'descending')).toEqual(['gamma', 'beta', 'Alfa', ''])
  })

  it('stabil: nilai sama mempertahankan urutan asal', () => {
    const baris = [{ id: 1, v: 'x' }, { id: 2, v: 'x' }, { id: 3, v: 'a' }]
    const kolom = { jenis: 'text' as const, mentah: (b: (typeof baris)[number]) => b.v, tampil: (b: (typeof baris)[number]) => b.v }
    expect(urutkanBaris(baris, kolom, 'ascending').map((b) => b.id)).toEqual([3, 1, 2])
    expect(urutkanBaris(baris, kolom, 'descending').map((b) => b.id)).toEqual([1, 2, 3])
  })
})

describe('RiwayatListSection — urut kolom (CR-309)', () => {
  const barisKp = (id: number, gol: string | null, tmt: string | null, pangkat = 'Penata'): RiwayatRow => ({ id_riwayat_kp: id, status: 1, gol_ruang: gol, pangkat, jenis_kp: 'Reguler', no_sk: `SK-${id}`, tmtsk: tmt })

  it.each(Object.values(RIWAYAT_REGISTRY).map((c) => [c.jenis, c] as const))('jenis %s: setiap kolom + Status punya tombol urut', async (_jenis, config) => {
    balas({})
    const wrapper = await pasang(config)
    for (const col of config.columns) expect(ariaSort(wrapper, col.key), col.key).toBe('none')
    expect(ariaSort(wrapper, 'status')).toBe('none')
  })

  it('siklus 3 klik: naik → turun → kembali ke urutan bawaan server', async () => {
    balas({ kp: [barisKp(1, 'III/b', '2015-04-01'), barisKp(2, 'II/d', '2008-04-01'), barisKp(3, 'IV/a', '2023-04-01'), barisKp(4, 'III/a', '2011-04-01')] })
    const wrapper = await pasang(kp)
    expect(idBaris(wrapper)).toEqual([1, 2, 3, 4])

    await klik(wrapper, 'gol_ruang')
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('ascending')
    expect(idBaris(wrapper)).toEqual([2, 4, 1, 3])

    await klik(wrapper, 'gol_ruang')
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('descending')
    expect(idBaris(wrapper)).toEqual([3, 1, 4, 2])

    await klik(wrapper, 'gol_ruang')
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('none')
    expect(idBaris(wrapper)).toEqual([1, 2, 3, 4])

    await klik(wrapper, 'gol_ruang')
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('ascending')
  })

  it('pindah kolom mulai dari naik; kolom lama kembali netral', async () => {
    balas({ kp: [barisKp(1, 'III/b', '2015-04-01'), barisKp(2, 'II/d', '2023-04-01'), barisKp(3, 'IV/a', '2008-04-01')] })
    const wrapper = await pasang(kp)
    await klik(wrapper, 'gol_ruang')
    await klik(wrapper, 'gol_ruang')
    await klik(wrapper, 'tmtsk')
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('none')
    expect(ariaSort(wrapper, 'tmtsk')).toBe('ascending')
    expect(idBaris(wrapper)).toEqual([3, 1, 2])
  })

  it('angka berformat (Gaji Pokok, masa kerja) diurutkan sebagai angka; kosong di akhir pada kedua arah', async () => {
    const baris = (id: number, gaji: string | number | null, mk: number | null): RiwayatRow => ({ id_riwayat_kgb: id, status: 1, tmtsk: '2020-01-01', gaji_pokok: gaji, mker_gol_th: mk, no_sk: `SK-${id}`, jym: 'Pejabat' })
    balas({ kgb: [baris(1, '4.500.000', 10), baris(2, null, 2), baris(3, '900000', null), baris(4, 12000000, 9)] })
    const wrapper = await pasang(kgb)

    await klik(wrapper, 'gaji_pokok')
    expect(idBaris(wrapper)).toEqual([3, 1, 4, 2])
    await klik(wrapper, 'gaji_pokok')
    expect(idBaris(wrapper)).toEqual([4, 1, 3, 2])

    await klik(wrapper, 'mker_gol_th')
    expect(idBaris(wrapper)).toEqual([2, 4, 1, 3])
  })

  it('kolom berkode diurutkan menurut label; Status menurut labelnya', async () => {
    const baris = (id: number, jenis: string, status: number): RiwayatRow => ({ id_riwayat_alamat: id, status, jenis_alamat: jenis, alamat_utama: '2', alamat: `Jalan ${id}`, kabupaten_kota: 'Kota', provinsi: 'Provinsi' })
    balas({ alamat: [baris(1, '1', 2), baris(2, '3', 0), baris(3, '2', 1)] })
    const wrapper = await pasang(alamat)
    const kunci = alamat.primaryKey

    await klik(wrapper, 'jenis_alamat')
    // Domisili (2) < Kantor (3) < KTP (1)
    expect(idBaris(wrapper)).toEqual([3, 2, 1])
    expect(kunci).toBe('id_riwayat_alamat')

    await klik(wrapper, 'status')
    expect(ariaSort(wrapper, 'status')).toBe('ascending')
    const label = wrapper.findAll('[data-testid^="riwayat-row-"]').map((r) => r.findAll('td')[alamat.columns.length]!.text())
    expect(label).toEqual([...label].sort((a, b) => a.localeCompare(b, 'id')))
  })

  it('paginasi 5/halaman tetap; mengganti urutan kembali ke halaman 1', async () => {
    const gol = ['I/a', 'I/b', 'I/c', 'I/d', 'II/a', 'II/b', 'II/c']
    balas({ kp: gol.map((g, i) => barisKp(i + 1, g, `20${10 + i}-01-01`)).reverse() })
    const wrapper = await pasang(kp)
    expect(idBaris(wrapper)).toEqual([7, 6, 5, 4, 3])

    await wrapper.get('[aria-label="Halaman berikutnya"]').trigger('click')
    expect(idBaris(wrapper)).toEqual([2, 1])

    await klik(wrapper, 'gol_ruang')
    expect(idBaris(wrapper)).toEqual([1, 2, 3, 4, 5])
    await wrapper.get('[aria-label="Halaman berikutnya"]').trigger('click')
    expect(idBaris(wrapper)).toEqual([6, 7])
    await klik(wrapper, 'gol_ruang')
    expect(idBaris(wrapper)).toEqual([7, 6, 5, 4, 3])
  })

  it('pencarian tetap berlaku bersama urutan', async () => {
    balas({ kp: [barisKp(1, 'III/b', '2015-04-01', 'Penata Muda Tk. I'), barisKp(2, 'II/d', '2008-04-01', 'Pengatur Tk. I'), barisKp(3, 'III/a', '2011-04-01', 'Penata Muda')] })
    const wrapper = await pasang(kp)
    await klik(wrapper, 'gol_ruang')
    await wrapper.get('input[type="search"]').setValue('penata')
    await flushPromises()
    expect(idBaris(wrapper)).toEqual([3, 1])
    expect(ariaSort(wrapper, 'gol_ruang')).toBe('ascending')
  })

  it('dua bagian independen: mengurutkan Riwayat Pangkat tidak mengubah Riwayat Pendidikan', async () => {
    const pend = (id: number, tgl: string): RiwayatRow => ({ id_riwayat_pendidikan: id, status: 1, jenjang_pendidikan_singkat: 'S1', jurusan_pendidikan: 'Jurusan', institusi_pendidikan: 'Institusi', tgl_lulus: tgl })
    balas({ kp: [barisKp(1, 'III/b', '2015-04-01'), barisKp(2, 'II/d', '2008-04-01')], pendidikan: [pend(11, '2012-08-30'), pend(12, '2005-01-02')] })
    const wrapper = mount(
      { render: () => h('div', [h('div', { 'data-bagian': 'kp' }, [h(RiwayatListSection, { nip: NIP, config: kp, descriptor: descriptor(kp.jenis, kp.title) })]), h('div', { 'data-bagian': 'pendidikan' }, [h(RiwayatListSection, { nip: NIP, config: pendidikan, descriptor: descriptor(pendidikan.jenis, pendidikan.title) })])]) },
      { attachTo: document.body },
    )
    await flushPromises()
    const bagianKp = wrapper.get('[data-bagian="kp"]')
    const bagianPend = wrapper.get('[data-bagian="pendidikan"]')

    await klik(bagianKp, 'gol_ruang')
    expect(idBaris(bagianKp)).toEqual([2, 1])
    expect(idBaris(bagianPend)).toEqual([11, 12])
    expect(ariaSort(bagianPend, 'tgl_lulus')).toBe('none')

    await klik(bagianPend, 'tgl_lulus')
    await klik(bagianPend, 'tgl_lulus')
    expect(idBaris(bagianPend)).toEqual([11, 12])
    expect(ariaSort(bagianPend, 'tgl_lulus')).toBe('descending')
    expect(ariaSort(bagianKp, 'gol_ruang')).toBe('ascending')
    expect(idBaris(bagianKp)).toEqual([2, 1])
  })

  it('keyboard: tombol urut bisa difokus dan Enter/Spasi lewat <button> asli', async () => {
    balas({ kp: [barisKp(1, 'III/b', '2015-04-01')] })
    const wrapper = await pasang(kp)
    const tombol = wrapper.get('[data-testid="riwayat-sort-gol_ruang"]')
    expect(tombol.element.tagName).toBe('BUTTON')
    expect(tombol.attributes('type')).toBe('button')
    ;(tombol.element as HTMLButtonElement).focus()
    expect(document.activeElement).toBe(tombol.element)
  })
})
