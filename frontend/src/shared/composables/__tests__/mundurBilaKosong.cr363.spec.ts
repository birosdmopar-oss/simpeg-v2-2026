import { describe, expect, it } from 'vitest'
import { ref } from 'vue'

import { mundurBilaKosong } from '../useMuatDaftar'

describe('mundurBilaKosong (CR-363)', () => {
  it.each([
    ['halaman 3 habis, sisa 40 baris → halaman 2', 3, 0, 40, 2, true],
    ['tidak ada data sama sekali di halaman 2 → halaman 1', 2, 0, 0, 1, true],
    ['halaman masih berisi → tetap', 2, 5, 25, 2, false],
    ['halaman 1 kosong → tetap (tanpa muat berulang)', 1, 0, 0, 1, false],
  ])('%s', (_nama, awal, jumlah, total, akhir, mundur) => {
    const page = ref(awal)
    expect(mundurBilaKosong(page, { jumlah, total, perPage: 20 })).toBe(mundur)
    expect(page.value).toBe(akhir)
  })
})
