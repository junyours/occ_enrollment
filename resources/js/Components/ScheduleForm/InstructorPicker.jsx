import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { cn, formatFullName, hasEveryWord } from '@/Lib/Utils';

/** `groupOf` puts the instructors under headings, in the order in which they come. */
export default function InstructorPicker({ instructors, groupOf = () => undefined, value, onChange, label, disabled, invalid, placeholder, availability }) {
    const [open, setOpen] = useState(false);
    const chosen = instructors.find((instructor) => instructor.id == value);
    const groups = [...new Set(instructors.map(groupOf))];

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
            <PopoverContent align="start" className="w-[--radix-popover-trigger-width] min-w-64 p-0">
                <Command filter={hasEveryWord}>
                    <CommandInput placeholder="Search instructors" className="h-10 border-0 p-0 outline-none focus:ring-0" />
                    <CommandList>
                        <CommandEmpty>No instructor found.</CommandEmpty>
                        {groups.map((heading) => (
                            <CommandGroup key={heading ?? 'all'} heading={heading}>
                                {instructors.filter((instructor) => groupOf(instructor) === heading).map((instructor) => (
                                    <CommandItem
                                        key={instructor.id}
                                        value={String(instructor.id)}
                                        keywords={[formatFullName(instructor)]}
                                        onSelect={() => {
                                            onChange(instructor.id);
                                            setOpen(false);
                                        }}
                                        className="justify-between max-sm:min-h-11"
                                    >
                                        <span className="truncate">{formatFullName(instructor)}</span>
                                        {availability('instructor', instructor.id)}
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
