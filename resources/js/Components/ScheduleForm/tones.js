// The colors of the schedule form, in one place so that its guide shows the very same ones.

// A message: it stops the save, warns, is good news or is just a note.
export const MESSAGES = {
    stop: 'text-red-700 dark:text-red-400',
    warn: 'text-amber-700 dark:text-amber-400',
    good: 'text-green-700 dark:text-green-400',
    plain: 'text-muted-foreground',
};

// A block in the week. All that is busy is one grey, and the icons say why: the other
// colors are for this class, a free spot, a warning and a conflict.
export const BLOCKS = {
    busy: 'border border-gray-300 bg-gray-100 text-gray-700 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
    warn: 'border border-amber-400 bg-amber-100 text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200',
    stop: 'border border-red-400 bg-red-100 text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-200',
    mine: 'border-2 border-primary bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-100',
    free: 'border border-dashed border-green-500 bg-green-100 dark:border-green-700 dark:bg-green-950',
    // The classes of the section in its planner, as they are saved and once they are changed.
    own: 'border border-gray-400 bg-white text-gray-900 shadow-sm dark:border-zinc-500 dark:bg-zinc-700 dark:text-zinc-50',
    changed: 'border border-blue-300 bg-blue-100 text-blue-900 shadow-sm dark:border-blue-700 dark:bg-blue-950 dark:text-blue-100',
};

// The same on the strip of a phone.
export const BARS = {
    busy: 'bg-gray-400 dark:bg-zinc-600',
    warn: 'bg-amber-500',
    stop: 'bg-destructive',
    mine: 'border-2 border-primary',
};

// The icons that say whose time is taken. Not in blue, green, amber or red: those
// already say something in the week.
export const PARTS = {
    section: 'bg-slate-300 text-slate-800 dark:bg-slate-600 dark:text-slate-100',
    room: 'bg-cyan-200 text-cyan-800 dark:bg-cyan-900 dark:text-cyan-200',
    instructor: 'bg-violet-200 text-violet-700 dark:bg-violet-900 dark:text-violet-200',
};
