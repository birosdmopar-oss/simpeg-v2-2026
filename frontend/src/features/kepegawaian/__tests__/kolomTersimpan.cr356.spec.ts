import { afterEach, describe, expect, it, vi } from 'vitest'

import { DEFAULT_COLUMN_KEYS } from '../columns'
import { bacaKolomTersimpan, simpanKolom } from '../kolomTersimpan'

afterEach(() => {
  vi.restoreAllMocks()
  window.localStorage.clear()
})

describe('kolomTersimpan (CR-356 K-11)', () => {
  it('diingat per akun; akun lain dan tanpa akun memakai kolom bawaan', () => {
    simpanKolom(1, ['nama_nip', 'agama'])
    expect(bacaKolomTersimpan(1)).toEqual(['nama_nip', 'agama'])
    expect(bacaKolomTersimpan(2)).toEqual(DEFAULT_COLUMN_KEYS)
    expect(bacaKolomTersimpan(undefined)).toEqual(DEFAULT_COLUMN_KEYS)
  })

  it('kolom tak dikenal dan kolom SKP dibuang; isi rusak → bawaan', () => {
    simpanKolom(1, ['agama', 'kolom_lama', 'skp_hasil_akhir'])
    expect(bacaKolomTersimpan(1)).toEqual(['agama'])
    window.localStorage.setItem('simpeg:pegawai-kolom:1', '{rusak')
    expect(bacaKolomTersimpan(1)).toEqual(DEFAULT_COLUMN_KEYS)
  })

  it('penyimpanan ditolak browser → tidak melempar galat', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('penuh')
    })
    expect(() => simpanKolom(1, ['agama'])).not.toThrow()
  })
})
