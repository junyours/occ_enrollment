import { Download } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { saveExcel } from '@/Lib/saveExcel';
import { busyText } from '@/Lib/scheduleForm';
import { clashColumns, clashRows } from '@/Lib/studentClashes';
import { formatFullName } from '@/Lib/Utils';

/**
 * The button "See who", with the students that have another class then under what that is, and
 * an Excel file of them. `subject`, `section` and `meeting` are of the class that is scheduled.
 */
export default function StudentClashList({ groups, subject, section, meeting, className }) {
    const name = section.replace(/\s*-\s*/, '-');
    const download = () => saveExcel(
        `${name} ${subject} students with two classes`.replace(/[\\/:*?"<>|]/g, ' '),
        'Students',
        clashColumns,
        clashRows(groups, `${subject} (${name})`, meeting),
    );

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button type="button" variant="outline" className={className}>See who</Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                collisionPadding={24}
                aria-label="Students with another class at this time"
                className="flex max-h-[min(26rem,var(--radix-popover-content-available-height))] w-[min(26rem,calc(100vw-3rem))] flex-col p-0 text-sm"
            >
                <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-4">
                    {groups.map(({ row, students }) => (
                        <section key={row.id}>
                            <h3 className="text-xs text-muted-foreground">{busyText(row)}</h3>
                            <ul className="mt-1 space-y-1">
                                {students.map((student) => (
                                    <li key={student.id} className="flex items-baseline justify-between gap-3">
                                        <span className="font-medium">{formatFullName(student)}</span>
                                        <span className="shrink-0 text-xs text-muted-foreground">{student.section}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
                <div className="border-t p-2">
                    <Button type="button" variant="ghost" className="h-11 w-full sm:h-9" onClick={download}>
                        <Download aria-hidden="true" /> Download Excel
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
