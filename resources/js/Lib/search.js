/** Small letters without accents, so "pena" finds "Peña". */
export const plain = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
