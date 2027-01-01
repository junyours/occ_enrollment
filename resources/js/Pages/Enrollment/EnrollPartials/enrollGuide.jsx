import { createContext, useContext } from 'react';
import { UserPlus } from 'lucide-react';
import { BLOCKS } from '@/Components/ScheduleForm/tones';
import { cn } from '@/Lib/Utils';

// What the guide of the Enroll Student page says. Targets are `data-tour` attributes.

const strong = (text) => <strong className="font-medium text-foreground">{text}</strong>;

// The same colors as in the list and the week.
const COLORS = [
    ['changed', 'Blue', 'The student will be enrolled in it.'],
    ['warn', 'Yellow', 'It has a warning, like a subject already passed. Read it first. You can still enroll.'],
    ['stop', 'Red', "It can't be added, like the same subject twice. Take it out to go on."],
];

// The whole job in three parts, for someone who opens the page for the first time.
const PARTS = [
    ['Choose the student', 'The classes of the section are added for you.'],
    ['Check the classes', 'Take out what they passed, and add what they need to take again.'],
    ['Look at the week, then enroll', 'Nothing is saved until you click Enroll Student.'],
];

/** What was tried already on the made-up list: { add, takeOut }. */
export const Tried = createContext({});

function TryIt({ what, done, children }) {
    const isDone = useContext(Tried)[what];

    return (
        <p
            aria-live="polite"
            className={cn('rounded-lg px-3 py-2', isDone
                ? 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-200'
                : 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-100')}
        >
            {isDone ? done : children}
        </p>
    );
}

/** The page shows a made-up list meanwhile (practice.js), so the steps that say so can be tried. */
export function enrollGuide({ sectionName }) {
    return [
        {
            isIntro: true,
            icon: UserPlus,
            title: 'How enrolling works',
            next: 'Start the guide',
            body: (
                <>
                    <p>This page enrolls one student at a time in {sectionName}.</p>
                    <ol className="space-y-3 py-2">
                        {PARTS.map(([title, text], index) => (
                            <li key={title} className="flex gap-3">
                                <span aria-hidden="true" className="grid size-7 shrink-0 place-items-center rounded-full bg-primary/10 text-[13px] font-semibold text-primary">{index + 1}</span>
                                <span><strong className="block font-medium text-foreground">{title}</strong>{text}</span>
                            </li>
                        ))}
                    </ol>
                    <p>The guide uses a made-up student, so you can try things.</p>
                </>
            ),
        },
        {
            target: '[data-tour="enroll-student"]',
            title: 'Choose the student',
            body: (
                <p>
                    Type the name or the ID number. The student type is suggested from their
                    records, and you can change it.
                </p>
            ),
        },
        {
            target: '[data-tour="enroll-needs"]',
            title: 'Subjects to take again',
            isUsable: true,
            pointAt: '[data-tour="enroll-needs"] button[aria-label^="Add "]',
            body: (
                <>
                    <p>
                        If the student failed or dropped a subject before, it shows up here with the class
                        that fits best.
                    </p>
                    <TryIt what="add" done="Done. The box is green, and the class is in the list and the week.">Try it: click Add.</TryIt>
                    <p className="text-xs">This is practice. Nothing is saved.</p>
                </>
            ),
        },
        {
            target: '[data-tour="enroll-list"]',
            title: 'What the colors mean',
            placement: 'right',
            isUsable: true,
            pointAt: '[data-tour="enroll-list"] button[aria-label="Take out Programming 1"]',
            body: (
                <>
                    <p>The classes of the section are in the list already. Once a student is chosen, each one gets a color:</p>
                    <ul className="space-y-1.5">
                        {COLORS.map(([kind, name, text]) => (
                            <li key={kind} className="flex gap-2">
                                <span aria-hidden="true" className={cn('mt-1 h-4 w-6 shrink-0 rounded', BLOCKS[kind])} />
                                <span>{strong(`${name}:`)} {text}</span>
                            </li>
                        ))}
                    </ul>
                    <TryIt what="takeOut" done="Done. It is under the list now, and you can put it back.">Try it: take out Programming 1.</TryIt>
                </>
            ),
        },
        {
            target: '[data-tour="enroll-search"]',
            title: 'A class from another section',
            body: (
                <p>
                    Type a subject here to see its classes in every section, with the schedule and
                    the places left.
                </p>
            ),
        },
        {
            target: '[data-tour="enroll-week"]',
            title: 'Check the week, then enroll',
            placement: 'left',
            body: (
                <>
                    <p>The week always shows what is in the list, so you can see what is still free.</p>
                    <p>Nothing is saved until you click {strong('Enroll Student')}.</p>
                    <p>To see this again, click the question mark at the top.</p>
                </>
            ),
        },
    ];
}
