// Calendar helpers: 1-Click Google Calendar deep-link (DEF-01) + RFC 5545 (.ics) for Apple/Outlook.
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

/** Build an official Google Calendar pre-filled event URL (opens directly in Google Calendar app/browser). */
export function buildGoogleCalendarUrl({ title, start, end, location = '', description = '' }) {
  const params = new URLSearchParams({
    action: 'TEMPLATE',
    text: title || 'Jadwal After Schola',
    dates: toUtcStamp(start) + '/' + toUtcStamp(end),
    ctz: 'Asia/Jakarta',
  })
  if (location) params.set('location', location)
  if (description) params.set('details', description)
  return 'https://calendar.google.com/calendar/render?' + params.toString()
}

export function trialGoogleCalendarUrl({ childName, programName, branchName, trainerName, startsAt }) {
  const start = new Date(startsAt)
  const end = new Date(start.getTime() + 60 * 60 * 1000)
  return buildGoogleCalendarUrl({
    title: 'Trial After Schola: ' + (programName || 'Kelas Trial') + ' (' + (childName || 'Calon Siswa') + ')',
    start,
    end,
    location: branchName || 'Cabang After Schola',
    description:
      'Sesi Trial Gratis ' + (childName || '') +
      (programName ? ' — Program ' + programName : '') +
      (trainerName ? ' bersama Kak ' + trainerName : '') +
      '. Mohon hadir 10 menit sebelum sesi dimulai.',
  })
}

export function sessionGoogleCalendarUrl({ studentName, className, programName, branchName, meetingNo, date, startTime, endTime, mode, trainer }) {
  const start = new Date(date + 'T' + String(startTime).slice(0, 5) + ':00+07:00')
  const end = new Date(date + 'T' + String(endTime).slice(0, 5) + ':00+07:00')
  return buildGoogleCalendarUrl({
    title: 'After Schola: ' + className + ' (' + studentName + ')',
    start,
    end,
    location: mode === 'online' ? 'Kelas Online After Schola' : branchName || 'Cabang After Schola',
    description: (programName || 'Program Reguler') + ' — Pertemuan ' + meetingNo + (trainer ? ' bersama ' + trainer : ''),
  })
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

export function downloadTrialIcs({ id, childName, programName, branchName, trainerName, startsAt }) {
  const start = new Date(startsAt)
  const end = new Date(start.getTime() + 60 * 60 * 1000)
  const ics = buildIcsEvent({
    uid: 'trial-' + id + '@afterschola.id',
    title: 'Trial After Schola: ' + (programName || 'Kelas Trial') + ' (' + childName + ')',
    start,
    end,
    location: branchName || 'Cabang After Schola',
    description: 'Jadwal kelas trial ' + childName + (trainerName ? ' bersama Kak ' + trainerName : '') + ' di After Schola.',
  })
  triggerDownload(ics, 'trial-' + id + '.ics')
}
