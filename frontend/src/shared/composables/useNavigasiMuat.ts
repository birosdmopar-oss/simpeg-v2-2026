/**
 * CR-206 (permintaan Horii 02-12): `true` selama router sedang berpindah halaman (menunggu guard dan chunk halaman
 * tujuan), untuk `UiNavProgress`. Perpindahan yang dibatalkan karena digantikan navigasi baru tidak mematikan indikator
 * navigasi baru itu (dicocokkan lewat tujuan terakhir). Gagal/galat navigasi terakhir mematikan indikator.
 */
import { onBeforeUnmount, ref, type Ref } from 'vue'
import { useRouter, type RouteLocationNormalized, type Router } from 'vue-router'

export function pasangNavigasiMuat(router: Router): { memuat: Ref<boolean>; lepas: () => void } {
  const memuat = ref(false)
  let tujuan: RouteLocationNormalized | null = null

  const lepasSebelum = router.beforeEach((to) => {
    tujuan = to
    memuat.value = true
  })
  const lepasSesudah = router.afterEach((to) => {
    if (tujuan === null || to === tujuan) {
      tujuan = null
      memuat.value = false
    }
  })
  // CR-206 R1 (catatan 4): galat navigasi lama tidak mematikan indikator navigasi baru yang masih berjalan.
  const lepasGalat = router.onError((_err, to) => {
    if (tujuan !== null && to !== tujuan) return
    tujuan = null
    memuat.value = false
  })

  return {
    memuat,
    lepas: () => {
      lepasSebelum()
      lepasSesudah()
      lepasGalat()
    },
  }
}

export function useNavigasiMuat(): Ref<boolean> {
  const { memuat, lepas } = pasangNavigasiMuat(useRouter())
  onBeforeUnmount(lepas)
  return memuat
}
