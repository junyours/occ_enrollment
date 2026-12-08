import React, { useEffect, useId, useMemo, useRef, useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    Download,
    Mail,
    Phone,
    Search,
    SearchX,
    Users,
    X,
} from 'lucide-react';
import { formatName } from '@/Lib/InfoUtils';
import StudentListSkeleton from './StudentListSkeleton';
import * as XLSX from 'xlsx';
import { toast } from 'sonner';

const text = (value) => String(value ?? '').trim();

function prepareStudents(students) {
    return (Array.isArray(students) ? students : []).map((student, index) => {
        const name = text(formatName(student, { format: 'LFM' })) || 'Unnamed student';
        const id = text(student.user_id_no);
        const email = text(student.email_address);
        const contact = text(student.contact_number);
        const phone = contact.replace(/[^+\d]/g, '');

        return {
            key: student.id ?? (id || index),
            name,
            id,
            email,
            contact,
            gender: text(student.gender),
            emailHref: email ? 'mailto:' + encodeURIComponent(email) : undefined,
            phoneHref: /\d/.test(phone) ? 'tel:' + phone : undefined,
            searchText: [name, id, email, contact, phone].join(' ').toLowerCase(),
        };
    });
}

function filterStudents(students, searchTerm) {
    const terms = searchTerm.trim().toLowerCase().split(/\s+/).filter(Boolean);
    if (!terms.length) return students;

    return students.filter((student) =>
        terms.every((term) => student.searchText.includes(term)),
    );
}

/** "16 female · 18 male", with anyone not set last. */
function genderSummary(students) {
    const counts = new Map();
    students.forEach((student) => {
        const gender = student.gender ? student.gender.toLowerCase() : 'not set';
        counts.set(gender, (counts.get(gender) ?? 0) + 1);
    });

    return [...counts]
        .sort(([a], [b]) => (a === 'not set') - (b === 'not set') || a.localeCompare(b))
        .map(([gender, count]) => count + ' ' + gender)
        .join(' · ');
}

// A class is shown whole unless it's bigger than this; then 50 to a page.
const WHOLE_CLASS_UP_TO = 60;

/** An email or phone number in a table column: one line, cut short with "…" when narrow. */
function ContactCell({ value, href }) {
    if (!value) return <span className="text-xs text-muted-foreground">Not provided</span>;

    const Element = href ? 'a' : 'span';

    return (
        <Element
            href={href}
            title={value}
            className={[
                'block truncate rounded-sm',
                href
                    ? 'text-foreground/80 transition-colors hover:text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
                    : 'text-muted-foreground',
            ].join(' ')}
        >
            {value}
        </Element>
    );
}

function getPagination(total, pageSize, requestedPage) {
    const totalPages = Math.max(1, Math.ceil(total / pageSize));
    const page = Math.min(Math.max(1, requestedPage), totalPages);
    const startIndex = (page - 1) * pageSize;

    return { page, totalPages, startIndex, endIndex: Math.min(startIndex + pageSize, total) };
}

function ContactDetail({ icon: Icon, label, value, href, mobile = false }) {
    const Element = href ? 'a' : 'div';

    return (
        <Element
            href={href}
            className={[
                'flex min-w-0 items-center gap-2.5 rounded-md text-sm',
                mobile ? 'min-h-[44px] px-2 py-2' : 'py-1',
                href
                    ? 'text-foreground/80 transition-colors hover:text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
                    : 'text-muted-foreground',
            ].join(' ')}
        >
            <Icon aria-hidden="true" className="h-4 w-4 shrink-0 text-muted-foreground" />
            <span className="min-w-0 [overflow-wrap:anywhere]">
                <span className={mobile ? 'mb-0.5 block text-xs text-muted-foreground' : 'sr-only'}>
                    {label}{mobile ? '' : ': '}
                </span>
                <span>{value || 'Not provided'}</span>
            </span>
        </Element>
    );
}

function EmptyState({ hasSearch, onClear }) {
    const Icon = hasSearch ? SearchX : Users;

    return (
        <div className="flex min-h-[280px] flex-col items-center justify-center px-6 py-12 text-center">
            <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-muted">
                <Icon aria-hidden="true" className="h-6 w-6 text-muted-foreground" />
            </div>
            <h3 className="text-base font-semibold">
                {hasSearch ? 'No matching students' : 'No students yet'}
            </h3>
            <p className="mt-1.5 max-w-sm text-sm leading-relaxed text-muted-foreground">
                {hasSearch
                    ? 'Try a different name, ID number, email, or contact number.'
                    : 'Student records will appear here when they are available.'}
            </p>
            {hasSearch && (
                <Button type="button" variant="outline" size="sm" className="mt-5" onClick={onClear}>
                    Clear search
                </Button>
            )}
        </div>
    );
}

export default function StudentList({ students = [], isLoading = false, nameClass }) {
    const [searchTerm, setSearchTerm] = useState('');
    const [currentPage, setCurrentPage] = useState(1);
    // null until the instructor picks: the whole class, or 50 a page for a big one.
    const [itemsPerPage, setItemsPerPage] = useState(null);
    const searchRef = useRef(null);
    const instanceId = useId();

    const studentRows = useMemo(() => prepareStudents(students), [students]);
    const filteredStudents = useMemo(
        () => filterStudents(studentRows, searchTerm),
        [studentRows, searchTerm],
    );
    const summary = useMemo(() => genderSummary(studentRows), [studentRows]);

    // Only a big class gets pages (and a choice of how many to a page).
    const bigClass = studentRows.length > WHOLE_CLASS_UP_TO;
    const pageSize = bigClass ? itemsPerPage ?? 50 : 'all';
    const { page, totalPages, startIndex, endIndex } = getPagination(
        filteredStudents.length,
        pageSize === 'all' ? Math.max(1, filteredStudents.length) : pageSize,
        currentPage,
    );
    const currentStudents = filteredStudents.slice(startIndex, endIndex);
    const hasSearch = Boolean(searchTerm.trim());

    // Clamp immediately for rendering, then reconcile stored state when data shrinks.
    // Ignore temporary empty data while the parent is loading.
    useEffect(() => {
        if (!isLoading) setCurrentPage(page);
    }, [isLoading, page]);

    const clearSearch = () => {
        setSearchTerm('');
        setCurrentPage(1);
        searchRef.current?.focus();
    };

    const downloadStudents = () => {
        if (!studentRows.length) {
            toast.error('No students to download');
            return;
        }

        try {
            // Export all students, matching the original component's behavior.
            const excelData = studentRows.map((student, index) => ({
                'No.': index + 1,
                'ID Number': student.id || 'N/A',
                Name: student.name,
                Email: student.email || 'N/A',
                'Contact Number': student.contact || 'N/A',
                Gender: student.gender || 'N/A',
            }));

            const workbook = XLSX.utils.book_new();
            const worksheet = XLSX.utils.json_to_sheet(excelData);
            worksheet['!cols'] = [
                { wch: 6 },
                { wch: 18 },
                { wch: 38 },
                { wch: 34 },
                { wch: 20 },
                { wch: 14 },
            ];

            const classLabel = text(nameClass).replace(/[<>:"/\\|?*\u0000-\u001F]/g, '-').trim() || 'Class';
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Students');
            XLSX.writeFile(workbook, classLabel + ' - Students_List.xlsx');
            toast.success('Exported ' + studentRows.length + ' students');
        } catch (error) {
            console.error('Student export failed:', error);
            toast.error('Unable to export students. Please try again.');
        }
    };

    if (isLoading) {
        return (
            <div role="status" aria-busy="true">
                <span className="sr-only">Loading students…</span>
                <div aria-hidden="true"><StudentListSkeleton /></div>
            </div>
        );
    }

    return (
        <Card className="w-full min-w-0 gap-0 overflow-hidden rounded-2xl py-0 shadow-sm">
            {/* One row: who's in the class, then search and export. It wraps
                on narrow screens, search going full width. */}
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b p-3 sm:px-4">
                <div className="mr-auto flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5">
                    <h2 className="text-base font-semibold tracking-tight">Students</h2>
                    <Badge variant="secondary" className="self-center rounded-full px-2 font-medium tabular-nums">
                        {studentRows.length}
                    </Badge>
                    <p className="text-sm tabular-nums text-muted-foreground">
                        {summary || 'No students yet'}
                    </p>
                </div>

                <div className="flex w-full items-center gap-2 sm:w-auto">
                    <div className="relative min-w-0 flex-1 sm:w-72 sm:flex-none lg:w-80">
                        <Label htmlFor={instanceId + '-search'} className="sr-only">
                            Search students by name, ID, email, or phone
                        </Label>
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            ref={searchRef}
                            id={instanceId + '-search'}
                            type="search"
                            autoComplete="off"
                            placeholder="Search name, ID, email, or phone…"
                            value={searchTerm}
                            onChange={(event) => {
                                setSearchTerm(event.target.value);
                                setCurrentPage(1);
                            }}
                            className="h-11 rounded-lg bg-background pl-10 pr-11 sm:h-10 [&::-webkit-search-cancel-button]:appearance-none"
                        />
                        {searchTerm && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Clear student search"
                                onClick={clearSearch}
                                className="absolute right-0 top-0 h-11 w-11 rounded-l-none rounded-r-lg text-muted-foreground hover:text-foreground sm:h-10 sm:w-10"
                            >
                                <X aria-hidden="true" className="h-4 w-4" />
                            </Button>
                        )}
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={downloadStudents}
                        disabled={!studentRows.length}
                        title="Download all students as an Excel file"
                        aria-label="Export all students to Excel"
                        className="h-11 shrink-0 gap-2 sm:h-10"
                    >
                        <Download aria-hidden="true" className="h-4 w-4" />
                        Export
                    </Button>
                </div>
            </div>

            <p role="status" className="sr-only">
                {filteredStudents.length} {hasSearch ? 'matching students' : 'students'}.
            </p>

            {!filteredStudents.length ? (
                <EmptyState hasSearch={hasSearch} onClear={clearSearch} />
            ) : (
                <>
                    <div className="hidden md:block">
                        {/* One line per student. Every cell lines up on the text's
                            baseline, so a name that wraps keeps the rest in line. */}
                        <Table className="w-full min-w-[760px] table-fixed">
                            <caption className="sr-only">
                                {text(nameClass) ? 'Students in ' + text(nameClass) : 'Student roster'}
                            </caption>
                            <TableHeader>
                                <TableRow className="bg-muted/40 hover:bg-muted/40">
                                    <TableHead scope="col" className="h-11 w-12 px-3 text-right text-xs">No.</TableHead>
                                    <TableHead scope="col" className="h-11 px-3 text-xs">Student</TableHead>
                                    <TableHead scope="col" className="h-11 w-32 px-3 text-xs">ID no.</TableHead>
                                    <TableHead scope="col" className="h-11 px-3 text-xs">Email</TableHead>
                                    <TableHead scope="col" className="h-11 w-32 px-3 text-xs">Phone</TableHead>
                                    <TableHead scope="col" className="h-11 w-20 px-3 text-xs">Gender</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {currentStudents.map((student, index) => (
                                    <TableRow key={student.key} className="transition-colors hover:bg-muted/30">
                                        <TableCell className="px-3 py-2.5 text-right align-baseline tabular-nums text-muted-foreground">
                                            {startIndex + index + 1}
                                        </TableCell>
                                        <TableCell className="whitespace-normal px-3 py-2.5 align-baseline font-medium text-foreground [overflow-wrap:anywhere]">
                                            {student.name}
                                        </TableCell>
                                        <TableCell className="truncate px-3 py-2.5 align-baseline font-mono text-xs text-muted-foreground">
                                            {student.id || 'Not provided'}
                                        </TableCell>
                                        <TableCell className="px-3 py-2.5 align-baseline">
                                            <ContactCell value={student.email} href={student.emailHref} />
                                        </TableCell>
                                        <TableCell className="px-3 py-2.5 align-baseline tabular-nums">
                                            <ContactCell value={student.contact} href={student.phoneHref} />
                                        </TableCell>
                                        <TableCell className="truncate px-3 py-2.5 align-baseline text-muted-foreground">
                                            {student.gender || 'Not set'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>

                    <ul className="m-0 grid list-none gap-3 bg-muted/10 p-3 md:hidden">
                        {currentStudents.map((student, index) => (
                            <li key={student.key} className="overflow-hidden rounded-xl border bg-card">
                                <div className="flex items-start gap-3 p-4">
                                    <div
                                        aria-label={'Student ' + (startIndex + index + 1)}
                                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-sm font-semibold tabular-nums text-primary"
                                    >
                                        {String(startIndex + index + 1).padStart(2, '0')}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <h3 className="text-base font-semibold leading-snug [overflow-wrap:anywhere]">
                                            {student.name}
                                        </h3>
                                        <div className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                            <span className="min-w-0 font-mono [overflow-wrap:anywhere]">
                                                ID: {student.id || 'Not provided'}
                                            </span>
                                            {student.gender && (
                                                <>
                                                    <span aria-hidden="true">·</span>
                                                    <span>{student.gender}</span>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <div className="border-t bg-muted/20 px-2 py-1">
                                    <ContactDetail mobile icon={Mail} label="Email" value={student.email} href={student.emailHref} />
                                    <ContactDetail mobile icon={Phone} label="Contact number" value={student.contact} href={student.phoneHref} />
                                </div>
                            </li>
                        ))}
                    </ul>

                    {!bigClass ? (
                        // Everyone fits: no page controls. A search still says how many matched.
                        hasSearch && (
                            <p className="border-t px-4 py-3 text-sm tabular-nums text-muted-foreground">
                                <span className="font-medium text-foreground">{filteredStudents.length}</span>
                                {' '}of {studentRows.length} students match
                            </p>
                        )
                    ) : (
                        // A big class: how many show at once, and the pages.
                        <div className="flex flex-col items-center justify-between gap-3 border-t px-4 py-3 lg:flex-row">
                            <p className="text-center text-sm tabular-nums text-muted-foreground lg:text-left">
                                Showing <span className="font-medium text-foreground">{startIndex + 1}–{endIndex}</span>
                                {' '}of <span className="font-medium text-foreground">{filteredStudents.length}</span>
                                {hasSearch ? ' matches' : ' students'}
                            </p>

                            <div className="flex flex-wrap items-center justify-center gap-x-4 gap-y-3">
                                <div className="flex items-center gap-2">
                                    <Label htmlFor={instanceId + '-page-size'} className="text-sm font-normal text-muted-foreground">
                                        Rows per page
                                    </Label>
                                    <Select
                                        value={String(pageSize)}
                                        onValueChange={(value) => {
                                            setItemsPerPage(value === 'all' ? 'all' : Number(value));
                                            setCurrentPage(1);
                                        }}
                                    >
                                        <SelectTrigger
                                            id={instanceId + '-page-size'}
                                            className="h-11 min-h-[44px] w-[88px] rounded-lg bg-background"
                                        >
                                            <SelectValue placeholder="Rows" />
                                        </SelectTrigger>
                                        <SelectContent position="popper" align="end">
                                            {[['10', '10'], ['25', '25'], ['50', '50'], ['all', 'All']].map(([value, label]) => (
                                                <SelectItem key={value} value={value}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {totalPages > 1 && (
                                    <nav aria-label="Student pagination" className="flex items-center gap-1.5">
                                        <Button type="button" variant="outline" size="icon" className="hidden h-11 w-11 sm:inline-flex" aria-label="First page" title="First page" disabled={page === 1} onClick={() => setCurrentPage(1)}>
                                            <ChevronsLeft aria-hidden="true" className="h-4 w-4" />
                                        </Button>
                                        <Button type="button" variant="outline" size="icon" className="h-11 w-11" aria-label="Previous page" title="Previous page" disabled={page === 1} onClick={() => setCurrentPage(page - 1)}>
                                            <ChevronLeft aria-hidden="true" className="h-4 w-4" />
                                        </Button>
                                        <span className="px-2 text-sm tabular-nums text-muted-foreground">
                                            <span className="font-medium text-foreground">{page}</span> / {totalPages}
                                            <span className="sr-only"> pages</span>
                                        </span>
                                        <Button type="button" variant="outline" size="icon" className="h-11 w-11" aria-label="Next page" title="Next page" disabled={page === totalPages} onClick={() => setCurrentPage(page + 1)}>
                                            <ChevronRight aria-hidden="true" className="h-4 w-4" />
                                        </Button>
                                        <Button type="button" variant="outline" size="icon" className="hidden h-11 w-11 sm:inline-flex" aria-label="Last page" title="Last page" disabled={page === totalPages} onClick={() => setCurrentPage(totalPages)}>
                                            <ChevronsRight aria-hidden="true" className="h-4 w-4" />
                                        </Button>
                                    </nav>
                                )}
                            </div>
                        </div>
                    )}
                </>
            )}
        </Card>
    );
}

