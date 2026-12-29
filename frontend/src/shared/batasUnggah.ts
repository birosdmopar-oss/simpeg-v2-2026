import { ref } from 'vue'

/** Nilai Web Config dari respons sesi. */
const BATAS_BAWAAN_MB = 5
export const batasUnggahMb = ref(BATAS_BAWAAN_MB)

export function terapkanBatasUnggah(mb?: number): void {
  batasUnggahMb.value = mb ?? BATAS_BAWAAN_MB
}
