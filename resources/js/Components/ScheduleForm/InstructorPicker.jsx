import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { cn, formatFullName, hasEveryWord } from '@/Lib/Utils';

/**
 * `groups` are the instructors under their headings (see Lib/instructorOrder). With `hoursOf`
 * the list shows how many hours a week each one has, and with `availability` who is free.
 * `wide` gives it room for all of that next to a narrow field.
 */
export default function InstructorPicker({ groups, value, onChange, label, disabled, invalid, placeholder, hoursOf, availability, wide = false }) {
    const [open, setOpen] = useState(false);
    const chosen = groups.flatMap(({ instructors }) => instructors).find((instructor) => instructor.id == value);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    role="combobox"
                    aria-expanded={open}
                    aria-label={`${label}: ${chosen ? formatFullName(chosen) : placeholder}`}
                    disabled={disabled}
                    className={cn(
                        'flex h-11 w-full items-center justify-between gap-2 rounded-md border border-input bg-transparent px-3 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50 sm:h-9',
                        !chosen && 'text-muted-foreground',
                        invalid && 'border-destructive',
                    )}
                >
                    <span className="truncate">{chosen ? formatFullName(chosen) : placeholder}</span>
                    <ChevronDown className="size-4 shrink-0 opacity-50" aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                collisionPadding={24}
                className={cn('w-[--radix-popover-trigger-width] p-0', wide ? 'min-w-[min(25rem,calc(100vw-3rem))]' : 'min-w-64')}
            >
                <Command filter={hasEveryWord}>
                    <CommandInput placeholder="Search instructors" className="h-10 border-0 p-0 outline-none focus:ring-0" />
                    {/* What the numbers are is only said once, above the first group that is in sight. */}
                    <CommandList className="max-h-[min(26rem,calc(var(--radix-popover-content-available-height)-3rem))] [&_[cmdk-group]:not([hidden])~[cmdk-group]_[data-unit]]:hidden">
                        <CommandEmpty>No instructor found.</CommandEmpty>
                        {groups.map(({ heading, instructors }) => (
                            <CommandGroup
                                key={heading ?? 'all'}
                                heading={heading && (
                                    <span className="flex gap-3">
                                        <span className="flex-1">{heading}</span>
                                        {hoursOf && <span data-unit className="font-normal">hours a week</span>}
                                        {hoursOf && availability && <span className="w-16" />}
                                    </span>
                                )}
                            >
                                {instructors.map((instructor) => (
                                    <CommandItem
                                        key={instructor.id}
                                        value={String(instructor.id)}
                                        keywords={[formatFullName(instructor)]}
                                        onSelect={() => {
                                            onChange(instructor.id);
                                            setOpen(false);
                                        }}
                                        className="group gap-3 max-sm:min-h-11"
                                    >
                                        {/* Grey when something is in the way. */}
                                        <span className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 group-has-[[data-tone=stop]]:text-muted-foreground">
                                            <span className="truncate">{formatFullName(instructor)}</span>
                                            {instructor.sections && (
                                                <span className="text-xs text-muted-foreground">{instructor.sections} {instructor.sections === 1 ? 'section' : 'sections'}</span>
                                            )}
                                        </span>
                                        {hoursOf && <span className="shrink-0 text-xs tabular-nums text-muted-foreground">{hoursOf(instructor.id)} h</span>}
                                        {availability && <span className="min-w-16 shrink-0 text-right">{availability('instructor', instructor.id)}</span>}
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
