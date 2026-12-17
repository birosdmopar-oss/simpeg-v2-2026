/**
 * CR-317 (audit #4): Filter Daftar Pegawai memuat 5 opsi master + periode SKP SEKALI per sesi, bukan tiap panel dibuka.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', () => ({ api: { get: vi.fn() } }))

import { api } from '@/lib/axios'
import { lupakanSemuaSimpanan } from '@/shared/services/masterOptionsCache'

import PegawaiFilterPanel, { type PegawaiFilter } from '../components/PegawaiFilterPanel.vue'

const get = vi.mocked(api.get)

const FILTER: PegawaiFilter = { status: '1', id_unit: '', id_satker: '', id_group_jabatan: '', id_sub_group_jabatan: '', id_jenis_pegawai: '', periode_skp: '', sort: 'nama', order: 'asc' } as PegawaiFilter

async function bukaPanel() {
  const w = mount(PegawaiFilterPanel, { props: { modelValue: { ...FILTER } } })
  await flushPromises()
  return w
}

beforeEach(() => {
  get.mockReset()
  get.mockImplementation((async (url: string) => {
    if (url === '/pegawai/periode-skp') return { data: [{ id: '2026', label: 'Tahun 2026' }] }
    if (url === '/master/unit/options') return { data: [{ id: '5', nama: 'Unit Uji', parent: null }] }
    return { data: [] }
  }) as never)
})

describe('PegawaiFilterPanel (CR-317)', () => {
  it('panel dibuka dua kali → 6 request saja (5 opsi master + periode SKP), bukan 12', async () => {
    const pertama = await bukaPanel()
    expect(get).toHaveBeenCalledTimes(6)
    pertama.unmount()

    const kedua = await bukaPanel()
    expect(get).toHaveBeenCalledTimes(6)
    expect(get.mock.calls.map((c) => c[0]).sort()).toEqual([
      '/master/group-jabatan/options',
      '/master/jenis-pegawai/options',
      '/master/satker/options',
      '/master/sub-group-jabatan/options',
      '/master/unit/options',
      '/pegawai/periode-skp',
    ])
    // Opsi dari cache tetap tampil di pembukaan kedua.
    expect(kedua.html()).toContain('Unit Kerja')
    kedua.unmount()
  })

  it('sesi baru (keluar) → opsi dimuat ulang', async () => {
    ;(await bukaPanel()).unmount()
    lupakanSemuaSimpanan()
    ;(await bukaPanel()).unmount()
    expect(get).toHaveBeenCalledTimes(12)
  })
})
