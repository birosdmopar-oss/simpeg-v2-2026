/**
 * Kalimat konfirmasi hapus pegawai (CR-219) — satu sumber untuk Daftar Pegawai dan Detail Pegawai.
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

import { teksKonfirmasiHapusPegawai } from '../teksHapusPegawai'

describe('teksKonfirmasiHapusPegawai', () => {
  it('memuat nama + NIP, permanen, akun dinonaktifkan dan dilepas (tidak dihapus), dan data terkait yang menghalangi', () => {
    expect(teksKonfirmasiHapusPegawai('Pegawai Contoh, S.Kom.', '000000000000000000')).toBe(
      'Apakah Anda yakin akan menghapus data pegawai Pegawai Contoh, S.Kom. (000000000000000000)? Data dan foto pegawai dihapus PERMANEN. ' +
        'Akun login pegawai ini dinonaktifkan dan dilepas dari NIP (tidak ikut dihapus). ' +
        'Pegawai yang masih punya data terkait (riwayat, jabatan, pengajuan, dll.) tidak dapat dihapus.',
    )
  })

  it('kedua halaman memakai fungsi ini dan tidak menyimpan salinan kalimat sendiri', () => {
    for (const berkas of ['DaftarPegawaiPage.vue', 'DetailPegawaiPage.vue']) {
      const sumber = readFileSync(resolve(__dirname, '../views', berkas), 'utf-8')
      expect(sumber).toContain('teksKonfirmasiHapusPegawai(')
      expect(sumber).not.toContain('akan dihapus PERMANEN')
      expect(sumber).not.toContain('dihapus PERMANEN. Akun login')
    }
  })
})
