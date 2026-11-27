// Pure frontend RFC 5545 (.ics) generator for adding trial & class schedules to phone/desktop calendars.
function toUtcStamp(date) {
  const pad = (n) => String(n).padStart(2, '0')
  return (
    date.getUTCFullYear() + pad(date.getUTCMonth() + 1) + pad(date.getUTCDate()) +
    'T' + pad(date.getUTCHours()) + pad(date.getUTCMinutes()) + pad(date.getUTCSeconds()) + 'Z'
  )
}

function escapeIcs(text) {
  return String(text || '')
    .replace(/\\/g, '\\\\')
    .replace(/\r?\n/g, '\\n')
    .replace(/,/g, '\\,')
    .replace(/;/g, '\\;')
}

export function buildIcsEvent({ uid, title, start, end, location = '', description = '' }) {
  return [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//After Schola//Portal Orang Tua//ID',
    'CALSCALE:GREGORIAN',
    'BEGIN:VEVENT',
    'UID:' + escapeIcs(uid),
    'DTSTAMP:' + toUtcStamp(new Date()),
    'DTSTART:' + toUtcStamp(start),
    'DTEND:' + toUtcStamp(end),
    'SUMMARY:' + escapeIcs(title),
    location ? 'LOCATION:' + escapeIcs(location) : null,
    description ? 'DESCRIPTION:' + escapeIcs(description) : null,
    'END:VEVENT',
    'END:VCALENDAR',
  ]
    .filter(Boolean)
    .join('\r\n')
}

function triggerDownload(icsContent, filename) {
  const blob = new Blob([icsContent], { type: 'text/calendar;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export function downloadSessionIcs({ id, studentName, className, programName, branchName, meetingNo, date, startTime, endTime, mode, trainer }) {
  const start = new Date(date + 'T' + String(startTime).slice(0, 5) + ':00+07:00')
  const end = new Date(date + 'T' + String(endTime).slice(0, 5) + ':00+07:00')
  const ics = buildIcsEvent({
    uid: 'session-' + id + '@afterschola.id',
    title: 'After Schola: ' + className + ' (' + studentName + ')',
    start,
    end,
    location: mode === 'online' ? 'Kelas Online After Schola' : branchName || 'Cabang After Schola',
    description: (programName || 'Program Reguler') + ' — Pertemuan ' + meetingNo + (trainer ? ' bersama ' + trainer : ''),
  })
  triggerDownload(ics, 'jadwal-' + date + '-p' + meetingNo + '.ics')
}

export function downloadTrialIcs({ id, childName, programName, branchName, startsAt }) {
  const start = new Date(startsAt)
  const end = new Date(start.getTime() + 60 * 60 * 1000)
  const ics = buildIcsEvent({
    uid: 'trial-' + id + '@afterschola.id',
    title: 'Trial After Schola: ' + (programName || 'Kelas Trial') + ' (' + childName + ')',
    start,
    end,
    location: branchName || 'Cabang After Schola',
    description: 'Jadwal kelas trial ' + childName + ' di After Schola.',
  })
  triggerDownload(ics, 'trial-' + id + '.ics')
}
