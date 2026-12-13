/**
 * Endereço da API.
 *
 * Caminho relativo de propósito: o Apache do frontend encaminha /api para o
 * container da API (frontend/docker/app.conf). Assim o sistema funciona em
 * http://localhost:8080, http://127.0.0.1:8080 ou pelo IP da máquina na rede,
 * sem editar este arquivo e sem depender de CORS.
 */
export const API_BASE_URL = '/api';
