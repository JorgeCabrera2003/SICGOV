/**
 * CONTROLADOR: Reportes - SICGOV
 * Maneja la interacción del panel de reportes, configuración de parámetros y alertas de error.
 */

function mostrarAlertaReporte({ icon = 'error', title = 'Error', text = 'No existen los datos solicitados para dicho reporte.' }) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon,
            title,
            text,
            confirmButtonText: 'Entendido'
        });
    } else {
        alert(`${title}: ${text}`);
    }
}

function inicializarControladorReportes() {
    const btns = document.querySelectorAll('.btn-config-report');
    const modalElement = document.getElementById('modalConfigReporte');

    // Mostrar alerta si viene redirigido con parámetro de error en la URL (fallback sin JS)
    const params = new URLSearchParams(window.location.search);
    const errorCode = params.get('error');
    if (errorCode) {
        const msg = params.get('msg') || (errorCode === 'sin_datos'
            ? 'No existen los datos solicitados para generar el reporte PDF.'
            : 'No se pudo generar el reporte solicitado.');
        mostrarAlertaReporte({
            icon: errorCode === 'sin_datos' || errorCode === 'rango_invalido' ? 'warning' : 'error',
            title: errorCode === 'sin_datos' ? 'Sin datos disponibles' : 'Error en reporte',
            text: msg
        });
        params.delete('error');
        params.delete('msg');
        const cleanQuery = params.toString();
        const cleanUrl = window.location.pathname + (cleanQuery ? '?' + cleanQuery : '');
        window.history.replaceState({}, document.title, cleanUrl);
    }

    if (!modalElement) return;

    const modal = new bootstrap.Modal(modalElement);
    const inputTipo = document.getElementById('reportTipo');
    const tituloModal = document.getElementById('tituloConfigModal');
    const form = document.getElementById('formConfigReporte');
    const btnSubmit = document.getElementById('btnGenerarReportePdf');

    // Manejar clics en los botones de reporte para abrir configuración
    btns.forEach(btn => {
        btn.addEventListener('click', function () {
            const tipo = this.getAttribute('data-tipo');
            const titulo = this.closest('.card-body').querySelector('h5').innerText;

            if (form) form.reset();
            inputTipo.value = tipo;
            if (tituloModal) {
                tituloModal.innerText = 'Configurar Reporte: ' + titulo;
            }

            modal.show();
        });
    });

    if (!form) return;

    // Interceptar el envío para validar que existan datos antes de abrir una pestaña PDF
    form.addEventListener('submit', async function (e) {
        e.preventDefault();

        const fechaInicio = form.querySelector('input[name="fecha_inicio"]')?.value || '';
        const fechaFin = form.querySelector('input[name="fecha_fin"]')?.value || '';

        if (fechaInicio && fechaFin && fechaInicio > fechaFin) {
            mostrarAlertaReporte({
                icon: 'warning',
                title: 'Rango de fechas inválido',
                text: 'La fecha de inicio no puede ser mayor que la fecha de fin.'
            });
            return;
        }

        const originalHtml = btnSubmit ? btnSubmit.innerHTML : '';
        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Generando PDF...';
        }

        try {
            const formData = new FormData(form);
            formData.append('ajax', '1');

            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });

            const contentType = (response.headers.get('content-type') || '').toLowerCase();

            if (contentType.includes('application/json')) {
                const data = await response.json();
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                mostrarAlertaReporte({
                    icon: data.icon || 'error',
                    title: data.title || 'Sin datos disponibles',
                    text: data.message || data.mensaje || 'No existen los datos solicitados para generar el reporte PDF.'
                });
                return;
            }

            if (!response.ok || !contentType.includes('application/pdf')) {
                mostrarAlertaReporte({
                    icon: 'error',
                    title: 'Error al generar el reporte',
                    text: 'No se pudieron obtener los datos solicitados para generar el reporte PDF.'
                });
                return;
            }

            const blob = await response.blob();
            if (!blob || blob.size === 0) {
                mostrarAlertaReporte({
                    icon: 'warning',
                    title: 'Sin datos disponibles',
                    text: 'No existen los datos solicitados para generar el reporte PDF.'
                });
                return;
            }

            const blobUrl = URL.createObjectURL(blob);
            modal.hide();

            const pdfWindow = window.open(blobUrl, '_blank');
            if (!pdfWindow || pdfWindow.closed) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Reporte generado',
                        html: `<p class="mb-3">El reporte PDF está listo. Haz clic abajo para abrirlo:</p>
                               <a href="${blobUrl}" target="_blank" class="btn btn-primary rounded-pill px-4 fw-bold">
                                   <i class="bi bi-file-earmark-pdf me-2"></i>Abrir Reporte PDF
                               </a>`,
                        confirmButtonText: 'Cerrar'
                    });
                }
            }

            setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
        } catch (error) {
            console.error('Error al generar reporte PDF:', error);
            mostrarAlertaReporte({
                icon: 'error',
                title: 'Error de conexión',
                text: 'Ocurrió un problema al intentar generar el reporte PDF.'
            });
        } finally {
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = originalHtml;
            }
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', inicializarControladorReportes);
} else {
    inicializarControladorReportes();
}
