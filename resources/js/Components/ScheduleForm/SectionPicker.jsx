import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { byName, sectionName } from '@/Lib/scheduleProgress';
import { cn, hasEveryWord } from '@/Lib/Utils';
import ScheduleStatus from './ScheduleStatus';

/** The name of the section in the planner. Behind it are all sections of the program, with what they still need. */
export default function SectionPicker({ heading, yearLevels = [], current, disabled, onPick }) {
    const [open, setOpen] = useState(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    disabled={disabled || !yearLevels.length}
                    aria-label={`${heading}, choose another section`}
                    className="flex max-w-full items-center gap-2 rounded-md border bg-card py-1 pl-2.5 pr-2 text-left text-lg font-semibold leading-tight shadow-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:hover:bg-card"
                >
                    <span className="truncate">{heading}</span>
                    <ChevronDown className="size-4 shrink-0 opacity-60" aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                className="w-72 p-0"
                // The focus stays on the question that came instead: whether to discard the changes.
                onCloseAutoFocus={(event) => document.activeElement !== document.body && event.preventDefault()}
            >
                <Command filter={hasEveryWord} defaultValue={String(current)}>
                    <CommandInput placeholder="Find a section" className="h-10 border-0 p-0 outline-none focus:ring-0" />
                    <CommandList className="max-h-[min(36rem,calc(100vh-9rem))]">
                        <CommandEmpty>No section found.</CommandEmpty>
                        {yearLevels.filter(({ year_section }) => year_section.length).map(({ id, year_level_name, year_section }) => (
                            <CommandGroup key={id} heading={year_level_name}>
                                {[...year_section].sort(byName).map((section) => (
                                    <CommandItem
                                        key={section.id}
                                        value={String(section.id)}
                                        keywords={[sectionName(section), year_level_name]}
                                        aria-current={section.id === current || undefined}
                                        onSelect={() => {
                                            setOpen(false);
                                            if (section.id !== current) onPick(section);
                                        }}
                                        className={cn('flex-wrap items-start gap-x-3 gap-y-0', section.id === current && 'bg-primary/10 data-[selected=true]:bg-primary/15')}
                                    >
                                        {/* After a long name, the rest goes below it. */}
                                        <span className="min-w-9 font-semibold leading-snug">{sectionName(section)}</span>
                                        <ScheduleStatus schedule={section.schedule} className="ml-auto w-[calc(100%-3rem)]" />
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
