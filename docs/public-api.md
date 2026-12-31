# Enrollment totals for the school website

The school website can show live enrollment numbers from the SIS. It asks one address and gets
the totals back:

```
GET https://sis.example.edu/api/v1/public/enrollment
```

Put the address of your SIS in place of `sis.example.edu`. There is no key and no sign-in, and any
website may ask. Open the address in your browser to see the numbers of this moment.

In a hurry? Paste the [example](#example-to-copy) into a page of the website.

## The answer

```json
{
  "semester": "First Semester 2026–2027",
  "status": "open",
  "starts": "2026-07-01",
  "ends": "2026-08-15",
  "students": 3000,
  "departments": [
    { "code": "CBA", "name": "College of Business Administration", "students": 1600 },
    { "code": "CIT", "name": "College of Information Technology", "students": 800 },
    { "code": "TED", "name": "Teacher Education Department", "students": 600 }
  ],
  "programs": [
    { "code": "BSBA-MM", "name": "Bachelor of Science in Business Administration", "major": "Marketing Management", "department": "CBA", "students": 850 },
    { "code": "BSIT", "name": "Bachelor of Science in Information Technology", "major": null, "department": "CIT", "students": 800 },
    { "code": "BSBA-FM", "name": "Bachelor of Science in Business Administration", "major": "Financial Management", "department": "CBA", "students": 750 },
    { "code": "BSED-ENG", "name": "Bachelor of Secondary Education", "major": "English", "department": "TED", "students": 320 },
    { "code": "BEED", "name": "Bachelor of Elementary Education", "major": null, "department": "TED", "students": 280 }
  ],
  "year_levels": [
    { "name": "First Year", "students": 1100 },
    { "name": "Second Year", "students": 800 },
    { "name": "Third Year", "students": 600 },
    { "name": "Fourth Year", "students": 500 }
  ],
  "counted_at": "2026-07-20T09:00:00+08:00"
}
```

| Field | What it is |
|---|---|
| `semester` | The semester that is open for enrollment. When none is open, the current one. |
| `status` | `open`, `scheduled` (it opens on the `starts` day), `paused` (the registrar stopped it for now) or `closed` |
| `starts`, `ends` | The first and last day of enrollment |
| `students` | How many students are enrolled in that semester so far |
| `departments`, `programs` | The same students by department and by program, the largest first |
| `year_levels` | The same students by year level |
| `counted_at` | When the SIS counted them |

## Good to know

- **The numbers can be 10 minutes old.** The SIS counts once in that time and gives everyone the
  same answer.
- **They start again from 0** when a new enrollment opens. A department, program or year level is
  only listed once it has students.
- **Off-semester programs**, such as "BSBA-FM (OS)", are counted with their main program, as on the
  SIS's own public enrollment page.
- **While the SIS is down, there is no answer.** The example then shows nothing. To keep showing
  the last numbers, let the website's server ask the SIS and keep the answer there.
- **One internet address can ask 120 times a minute**, and gets `429` after that. Visitors never
  reach it, but a website's server can if it asks again for every visitor. Let it keep the answer
  for 10 minutes.
- **There are no names, ID numbers or hometowns in it.** Some towns have only a few students, so
  even a number could point to one person.

## Example to copy

It shows the semester, whether enrollment is open, the number of students and a bar for each
program. Paste it where the numbers should appear and change the address on the line with `SIS`.
A website on `https://` can only read a SIS on `https://`. The colors are in the `<style>` part.

```html
<section id="occ-enrollment" hidden>
  <header>
    <h2>Enrollment</h2>
    <span class="status"></span>
  </header>
  <p class="semester"></p>
  <p class="total"><strong></strong> students enrolled</p>
  <ul></ul>
  <p class="counted"></p>
</section>

<style>
  #occ-enrollment { max-width: 40rem; padding: 1.5rem; border: 1px solid #d7e0ef; border-radius: 1rem; background: #fff; color: #10203f; line-height: 1.5; }
  #occ-enrollment header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; }
  #occ-enrollment h2, #occ-enrollment p { margin: 0; }
  #occ-enrollment .status { padding: 0.2rem 0.75rem; border-radius: 1rem; background: #e8edf6; font-size: 0.875rem; font-weight: 600; }
  #occ-enrollment .status.open { background: #dcf4e4; color: #14532d; }
  #occ-enrollment .total { margin-top: 1rem; }
  #occ-enrollment .total strong { font-size: 2.75rem; line-height: 1.1; }
  #occ-enrollment ul { display: grid; gap: 0.875rem; margin: 1.25rem 0; padding: 0; list-style: none; }
  #occ-enrollment li { display: grid; grid-template-columns: 1fr auto; gap: 0.25rem 1rem; align-items: end; }
  #occ-enrollment li i { grid-column: 1 / -1; height: 0.5rem; border-radius: 0.25rem; background: #1d4ed8; }
  #occ-enrollment .semester, #occ-enrollment .counted { color: #55637d; font-size: 0.875rem; }
</style>

<script type="module">
  const SIS = 'https://sis.example.edu'

  const box = document.getElementById('occ-enrollment')
  const put = (part, text) => { box.querySelector(part).textContent = text }
  const day = (date) => new Date(`${date}T00:00`).toLocaleDateString('en-US', { dateStyle: 'long' })
  const element = (name, text) => Object.assign(document.createElement(name), { textContent: text })

  try {
    const answer = await fetch(`${SIS}/api/v1/public/enrollment`)
    if (!answer.ok) throw new Error(`The SIS answered ${answer.status}`)
    const enrollment = await answer.json()

    put('.semester', enrollment.semester)
    put('.status', {
      open: `Open until ${day(enrollment.ends)}`,
      scheduled: `Opens on ${day(enrollment.starts)}`,
      paused: 'Paused for now',
      closed: 'Closed',
    }[enrollment.status])
    box.querySelector('.status').classList.toggle('open', enrollment.status === 'open')

    put('.total strong', enrollment.students.toLocaleString('en-US'))
    for (const program of enrollment.programs) {
      const bar = element('i', '')
      bar.style.width = `${(program.students / enrollment.programs[0].students) * 100}%`
      const row = element('li', '')
      row.append(
        element('span', [program.name, program.major].filter(Boolean).join(', ')),
        element('b', program.students.toLocaleString('en-US')),
        bar,
      )
      box.querySelector('ul').append(row)
    }
    put('.counted', `Counted on ${new Date(enrollment.counted_at).toLocaleString('en-US', { dateStyle: 'long', timeStyle: 'short' })}`)

    box.hidden = false
  } catch (problem) {
    console.warn('The enrollment numbers are not shown:', problem)
  }
</script>
```

## Changing it

The code is in `app/Http/Controllers/Api/V1/PublicEnrollmentController.php` and its tests are in
`tests/Feature/Api/V1/PublicEnrollmentTest.php`. New fields can be added at any time. Don't rename
or take away a field, because the website would break. Everyone can read this address, so keep out
anything about one student.
