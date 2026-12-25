import { Coffee } from 'lucide-react'
import { cn } from '@/Lib/Utils'

// One a day, the same in the mobile app.
const FREE_DAY = ['Enjoy your free day.', 'Take it easy and recharge.', 'A good day to rest.', "Take a break. You've earned it."]
const DONE = ['Good work today. Time to rest.', 'Enjoy the rest of your day.', 'Take it easy and recharge.', 'You made it through today. Take a break.']

// No class left today, on the students' and the teachers' dashboard: a calm
// word instead of another day's classes. scheduled: some class has a day set;
// without any, a free day isn't known.
export default function FreeTime({ done, scheduled, today, className }) {
    if (!scheduled) {
        return <p className={cn('px-4 py-5 text-sm text-muted-foreground', className)}>Your classes have no schedule yet.</p>
    }

    const messages = done ? DONE : FREE_DAY

    return (
        <div className={cn('flex items-center gap-3 px-4 py-5', className)}>
            <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                <Coffee aria-hidden="true" className="size-5" />
            </span>
            <div className="min-w-0">
                <p className="text-sm font-medium">{done ? 'Done for today' : 'No classes today'}</p>
                <p className="text-sm text-muted-foreground">{messages[Number(today.slice(8)) % messages.length]}</p>
            </div>
        </div>
    )
}
