/**
 * Fondo 3D del acceso al panel: la misma escena del inicio, en modo `fondo`
 * (sin relato ni scroll), detrás de la foto del acceso. Con «reducir
 * movimiento», sin WebGL o en pantallas donde el panel visual está oculto,
 * queda la foto.
 */
import { iniciarEscenaDiferida } from './escena/arranque.js';

iniciarEscenaDiferida(document.querySelector('[data-ag-escena]'), { modo: 'fondo' });
