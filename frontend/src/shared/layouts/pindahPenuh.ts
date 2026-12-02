/**
 * CR-206 R1: jalan terakhir menuju halaman login bila navigasi SPA gagal (mis. chunk login tidak terunduh), supaya
 * pengguna tidak terkunci di balik lapisan "Keluar…". Dibungkus objek agar bisa diganti di test (jsdom tidak bernavigasi).
 */
export const pindahPenuh = {
  ke(href: string): void {
    window.location.assign(href)
  },
}
