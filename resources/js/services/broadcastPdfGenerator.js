import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import logoTamep from '../../images/logo-tamep-pdf.png';

const cargarImagen = (url) => {
  return new Promise((resolve) => {
    if (!url) return resolve(null);
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.src = url;
    img.onload = () => resolve(img);
    img.onerror = () => resolve(null);
  });
};

const formatearFecha = (fechaStr) => {
  if (!fechaStr) return '-';
  try {
    const d = new Date(fechaStr);
    if (isNaN(d.getTime())) return String(fechaStr);
    return d.toLocaleString('es-BO', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch {
    return String(fechaStr);
  }
};

export const generarReporteBroadcastPDF = async (campaign, recipients = [], lineAliases = { line1: 'Línea 1', line2: 'Línea 2' }) => {
  // Hoja Carta vertical (Letter: 215.9 x 279.4 mm)
  const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'letter' });
  const azulTamep = [0, 51, 102];
  const pageWidth = doc.internal.pageSize.getWidth();
  const pageHeight = doc.internal.pageSize.getHeight();
  const marginX = 14;

  const imgLogo = await cargarImagen(logoTamep);

  // --- ENCABEZADO INSTITUCIONAL ---
  if (imgLogo) {
    doc.addImage(imgLogo, 'PNG', marginX, 10, 24, 15);
  }

  doc.setFont('helvetica', 'bold').setFontSize(9.5).setTextColor(azulTamep[0], azulTamep[1], azulTamep[2]);
  doc.text('TRANSPORTE AÉREO MILITAR EMPRESA PÚBLICA', marginX + 27, 16);
  doc.setFont('helvetica', 'normal').setFontSize(7.5).setTextColor(110);
  doc.text(`Generado: ${formatearFecha(new Date().toISOString())}`, marginX + 27, 21.5);

  // Cuadro Código Reporte (Superior derecha)
  const boxW = 40;
  const boxX = pageWidth - marginX - boxW;
  const codigoCampana = `SMS-${String(campaign?.id || 0).padStart(4, '0')}`;
  doc.setDrawColor(azulTamep[0], azulTamep[1], azulTamep[2]).setLineWidth(0.5).rect(boxX, 10, boxW, 15);
  doc.setFont('helvetica', 'bold').setFontSize(6.5).setTextColor(azulTamep[0], azulTamep[1], azulTamep[2]);
  doc.text('CÓDIGO REPORTE', boxX + boxW / 2, 14.5, { align: 'center' });
  doc.setFontSize(10.5).setTextColor(0);
  doc.text(codigoCampana, boxX + boxW / 2, 21.5, { align: 'center' });

  // Título principal y línea divisoria
  doc.setFont('helvetica', 'bold').setFontSize(12.5).setTextColor(0);
  doc.text('REPORTE DE PASAJEROS NOTIFICADOS', pageWidth / 2, 33, { align: 'center' });
  doc.setDrawColor(azulTamep[0], azulTamep[1], azulTamep[2]).setLineWidth(0.3).line(marginX, 35.5, pageWidth - marginX, 35.5);

  // --- SECCIÓN 1: IDENTIFICACIÓN DE LA CAMPAÑA ---
  const filters = campaign?.filters || {};
  const vuelo = filters.flight_number ? `TM-${String(filters.flight_number).replace(/^TM-?/i, '')}` : 'N/A';
  const ruta = filters.origin && filters.destination ? `${filters.origin} - ${filters.destination}` : 'General';
  const total = campaign?.total_recipients ?? recipients.length;
  const entregados = campaign?.sent_count ?? recipients.filter((r) => r.status === 'sent').length;
  const fallidos = campaign?.failed_count ?? recipients.filter((r) => r.status === 'failed').length;
  const pendientes = Math.max(0, total - entregados - fallidos);

  autoTable(doc, {
    startY: 39,
    margin: { left: marginX, right: marginX },
    theme: 'striped',
    headStyles: { fillColor: azulTamep, textColor: [255, 255, 255], fontSize: 8, fontStyle: 'bold' },
    head: [[{ content: '1. IDENTIFICACIÓN DE LA CAMPAÑA Y RESUMEN DE ENTREGA', colSpan: 3 }]],
    body: [
      [
        { content: `Campaña: ${campaign?.title || 'Aviso Masivo SMS'}`, colSpan: 2, styles: { fontStyle: 'bold' } },
        `Fecha Envío: ${formatearFecha(campaign?.created_at)}`,
      ],
      [
        `Vuelo: ${vuelo}  |  Ruta: ${ruta}`,
        `Responsable: ${campaign?.user?.name || 'Administrador'}`,
        `Total: ${total}  |  Entregados: ${entregados}  |  Fallidos: ${fallidos}  |  Cola: ${pendientes}`,
      ],
    ],
    styles: { fontSize: 7.5, cellPadding: 2.2, textColor: [30, 41, 59] },
  });

  // --- SECCIÓN 2: LISTADO DE PASAJEROS NOTIFICADOS ---
  const yPos = doc.lastAutoTable.finalY + 6;
  doc.setFont('helvetica', 'bold').setFontSize(8.5).setTextColor(azulTamep[0], azulTamep[1], azulTamep[2]);
  doc.text('2. DETALLE DE PASAJEROS NOTIFICADOS Y MENSAJES RECIBIDOS', marginX, yPos);

  const filasPasajeros = recipients.map((r, idx) => {
    const pnr = r.booking_reference || r.lead?.booking_reference || '-';
    let linea = '-';
    if (r.channel_used === 'sms_l1' || (r.gateway_message_id && r.gateway_message_id.startsWith('L1:'))) {
      linea = lineAliases.line1 || 'Línea 1';
    } else if (r.channel_used === 'sms_l2' || (r.gateway_message_id && r.gateway_message_id.startsWith('L2:'))) {
      linea = lineAliases.line2 || 'Línea 2';
    }

    let estado = 'EN COLA';
    if (r.status === 'sent') estado = 'ENTREGADO';
    else if (r.status === 'failed') estado = 'FALLIDO';
    else if (r.status === 'cancelled') estado = 'CANCELADO';

    return [
      String(idx + 1),
      r.passenger_name || 'Pasajero',
      pnr,
      r.phone || '-',
      r.flight_number || '-',
      linea,
      estado,
      r.message || campaign?.message || '-',
    ];
  });

  autoTable(doc, {
    startY: yPos + 3,
    margin: { left: marginX, right: marginX, bottom: 16 },
    theme: 'grid',
    headStyles: { fillColor: [50, 50, 50], textColor: [255, 255, 255], fontSize: 7, fontStyle: 'bold' },
    head: [['#', 'PASAJERO', 'PNR', 'TELÉFONO', 'VUELO', 'LÍNEA', 'ESTADO', 'MENSAJE RECIBIDO']],
    body: filasPasajeros.length ? filasPasajeros : [['-', 'Sin pasajeros registrados', '-', '-', '-', '-', '-', '-']],
    styles: { fontSize: 6.8, cellPadding: 1.8, valign: 'middle', overflow: 'linebreak', textColor: [30, 41, 59] },
    columnStyles: {
      0: { cellWidth: 7, halign: 'center' },
      1: { cellWidth: 28, fontStyle: 'bold' },
      2: { cellWidth: 14, halign: 'center' },
      3: { cellWidth: 18, halign: 'center' },
      4: { cellWidth: 13, halign: 'center' },
      5: { cellWidth: 15, halign: 'center' },
      6: { cellWidth: 17, halign: 'center', fontStyle: 'bold' },
      7: { cellWidth: 'auto' },
    },
    didParseCell(data) {
      if (data.section === 'body' && data.column.index === 6) {
        const val = data.cell.raw;
        if (val === 'ENTREGADO') {
          data.cell.styles.textColor = [22, 101, 52];
          data.cell.styles.fillColor = [220, 252, 231];
        } else if (val === 'FALLIDO') {
          data.cell.styles.textColor = [153, 27, 27];
          data.cell.styles.fillColor = [254, 226, 226];
        }
      }
    },
  });

  // Nota aclaratoria al final del reporte
  let notaY = doc.lastAutoTable.finalY + 8;
  if (notaY > pageHeight - 18) {
    doc.addPage();
    notaY = 20;
  }
  doc.setFont('helvetica', 'italic').setFontSize(7.5).setTextColor(90);
  doc.text(
    'Nota: La lista de pasajeros notificados contenida en el presente reporte fue proporcionada por el responsable de las notificaciones.',
    marginX,
    notaY,
    { maxWidth: pageWidth - marginX * 2 }
  );

  // Numeración de páginas en todas las hojas
  const totalPages = doc.internal.getNumberOfPages();
  for (let i = 1; i <= totalPages; i++) {
    doc.setPage(i);
    doc.setFont('helvetica', 'normal').setFontSize(7).setTextColor(120);
    doc.text(
      `TRANSPORTE AÉREO MILITAR EMPRESA PÚBLICA • ${codigoCampana} • Página ${i} de ${totalPages}`,
      pageWidth - marginX,
      pageHeight - 8,
      { align: 'right' }
    );
  }

  const safeTitle = (campaign?.title || `campana_${campaign?.id || 'sms'}`).replace(/[^a-zA-Z0-9_-]+/g, '_');
  doc.save(`reporte_sms_${campaign?.id || '0'}_${safeTitle}.pdf`);
};
