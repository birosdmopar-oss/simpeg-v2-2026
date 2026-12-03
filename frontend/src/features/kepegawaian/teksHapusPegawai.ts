/**
 * Kalimat konfirmasi hapus pegawai (CR-219) — satu sumber untuk dialog di Daftar Pegawai dan Detail Pegawai.
 *
 * Disesuaikan dengan `SiklusPegawai::hapus` di backend: baris pegawai dan galeri fotonya dihapus fisik; akun login
 * ber-NIP itu TIDAK dihapus dan TIDAK menghalangi hapus — dilepas dari NIP dan dinonaktifkan; yang menghalangi (422)
 * hanyalah data terkait ber-FK (riwayat, jabatan, pengajuan, dll.). Kalimat tanya pembuka mengikuti legacy
 * (`views/hr/employee/form.php:496`: "Apakah anda yakin akan menghapus data pegawai <nama>?").
 */
export function teksKonfirmasiHapusPegawai(nama: string, nip: string): string {
  return (
    `Apakah Anda yakin akan menghapus data pegawai ${nama} (${nip})? ` +
    'Data dan foto pegawai dihapus PERMANEN. Akun login pegawai ini dinonaktifkan dan dilepas dari NIP (tidak ikut dihapus). ' +
    'Pegawai yang masih punya data terkait (riwayat, jabatan, pengajuan, dll.) tidak dapat dihapus.'
  )
}
