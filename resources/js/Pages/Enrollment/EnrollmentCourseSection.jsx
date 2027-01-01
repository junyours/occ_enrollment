import React, { useEffect, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { usePage, useForm } from "@inertiajs/react";
import { cn } from "@/Lib/Utils"
import { correction } from "@/Lib/semester";
import { Button } from "@/Components/ui/button"
import { SemesterNote } from "@/Components/SemesterNote";
import { useToast } from "@/hooks/use-toast";
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from "@/Components/ui/card"
import axios from "axios";
import { Separator } from "@/Components/ui/separator"
import { PageTitle } from "@/Components/ui/PageTitle";
import EnhancedDownloadDialog from "./EnhancedDownloadDialog";
import AddNewSection from "./CourseSectionPartials/AddNewSection";
import YearLevelSections from "./CourseSectionPartials/YearLevelSections";
import { useQuery } from "@tanstack/react-query";
import SectionsDashboardSkeleton from "./Skeleton/SectionsDashboardSkeleton";
import HistoryButtons from "@/Components/ui/HistoryButtons";
import { CirclePause } from "lucide-react";

export default function EnrollmentCourseSection({ courseId, error, course, schoolYearId, allowEnrollment, viewOnly = false, forSchoolYear = false, semester, schoolYear }) {
    const { auth } = usePage().props;
    const user = auth.user;

    const { toast } = useToast()
    const [isDialogOpen, setIsDialogOpen] = useState(false);

    const [editing, setEditing] = useState(false);

    const [isDownloading, setIsDownloading] = useState(false);

    const { data, setData, post, processing, errors, reset, setError, clearErrors } = useForm({
        id: 0,
        course_id: courseId,
        year_level_id: 0,
        section: "",
        max_students: 50
    });

    const yearLevel =
        data.year_level_id === 1 ? 'First year' :
            data.year_level_id === 2 ? 'Second year' :
                data.year_level_id === 3 ? 'Third year' :
                    data.year_level_id === 4 ? 'Fourth year' : '';

    const getEnrollmentCourseSection = async () => {
        try {
            const response = await axios.post(`/enrollment/${courseId}/${schoolYearId}`)
            return response.data
        } catch (error) {
            console.log(error);
        }
    }

    const { data: sections, isLoading, refetch } = useQuery({
        queryKey: ['enrollment.course.section', courseId, schoolYearId],
        queryFn: getEnrollmentCourseSection,
    })

    const yearLevels = sections?.year_levels;
    // The registrar can stop program heads from adding and deleting sections.
    const sectionsLocked = user.user_role == "program_head" && !!sections?.locked_parts?.includes("classes");

    const showLockError = (errors) => {
        if (!errors.schedule_lock) return;
        toast({ description: errors.schedule_lock, variant: "destructive" });
        refetch();
    };

    const createNewSection = (year_level_id) => {
        setData('year_level_id', year_level_id);
        setIsDialogOpen(true);

        yearLevels.some((yearLevel) => {
            if (yearLevel.id == year_level_id) {
                const yearSection = yearLevel.year_section.length;

                const sectionLetter = String.fromCharCode(65 + yearSection);

                setData('section', sectionLetter)
                return true;
            }
        });
    };

    const maxStudentsOnChange = (e) => {
        const { name, value } = e.target;
        if (!value) {
            setError('max_students', { error: true })
        } else {
            clearErrors();
        }

        // Allow only numbers
        if (!/^\d*$/.test(value)) return;

        setData("max_students", value);
        clearErrors(name)
    };

    const sectionOnChange = (e) => {
        const { name, value } = e.target;
        if (!value) {
            setError('section', { error: true })
        } else {
            clearErrors();
        }

        setData("section", value);
        clearErrors(name)
    };

    const handleSubmit = (e) => {
        e.preventDefault();

        const maxStudents = parseInt(data.max_students, 10);

        if (!maxStudents || maxStudents < 15 || maxStudents > 100) {
            setError("max_students", "Max students must be between 15 and 100.");
            return;
        }

        post(route('add.new.section', { schoolYearId, ...correction(forSchoolYear) }), {
            onSuccess: async () => {
                reset();
                setIsDialogOpen(false);
                toast({
                    description: "Section added successfully.",
                    variant: "success",
                });
                await refetch();
            },
            onError: (errors) => {
                if (errors.schedule_lock) setIsDialogOpen(false);
                showLockError(errors);
                if (errors.curriculum_id) {
                    toast({
                        description: errors.curriculum_id,
                        variant: "destructive",
                    });
                }
            },
            preserveScroll: true,
        });
    };

    const submitEdit = (e) => {
        post(route('edit.section', correction(forSchoolYear)), {
            onSuccess: async () => {
                reset();
                toast({
                    description: "Section edited successfully.",
                    variant: "success",
                });
                await refetch();
                reset();
                setEditing(false);
            },
            onError: (errors) => {
                if (errors.schedule_lock) setEditing(false);
                showLockError(errors);
                if (errors.curriculum_id) {
                    toast({
                        description: errors.curriculum_id,
                        variant: "destructive",
                    });
                }
            },
            preserveScroll: true,
        });
    };

    const closeAddingSectionDialog = () => {
        setIsDialogOpen(false)
        clearErrors()
    }

    if (error) return

    return (
        <div className="container space-y-4">
            <div className='flex gap-2 w-full'>
                <HistoryButtons button='forward' />
                <PageTitle className="w-full" align="center"> {course.course_name} {course.major && ` MAJOR IN ${course.major}`}</PageTitle>
            </div>

            {/* A closed semester has its own note, and the School Year page has no Enroll button. */}
            {!allowEnrollment && !viewOnly && !forSchoolYear && (
                <SemesterNote icon={CirclePause} title={auth.semester?.status === 'preparing' ? 'Enrollment is not open yet' : 'Enrollment is paused'}>
                    Students can’t be enrolled right now. Everything else still works.
                </SemesterNote>
            )}

            {isLoading ? (
                <SectionsDashboardSkeleton />
            ) : yearLevels && yearLevels.length > 0 ? (
                <div className="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    {yearLevels.map((yearLevel) => (
                        <Card key={yearLevel.id} className={cn("w-full")}>
                            <div className="flex justify-between items-center mb-2">
                                <CardHeader>
                                    <CardTitle className="text-2xl">{yearLevel.year_level_name}</CardTitle>
                                </CardHeader>
                                {user.user_role == "program_head" && !viewOnly && (
                                    <CardHeader className="px-6 mt-4">
                                        <Button
                                            disabled={sectionsLocked}
                                            onClick={() => createNewSection(yearLevel.id)}
                                        >
                                            Add Section
                                        </Button>
                                    </CardHeader>
                                )}
                            </div>
                            <Separator />
                            <CardContent className="grid gap-4 pt-6">
                                <YearLevelSections
                                    yearLevel={yearLevel}
                                    editing={editing}
                                    data={data}
                                    sectionOnChange={sectionOnChange}
                                    errors={errors}
                                    maxStudentsOnChange={maxStudentsOnChange}
                                    setEditing={setEditing}
                                    reset={reset}
                                    clearErrors={clearErrors}
                                    forSchoolYear={forSchoolYear}
                                    courseId={courseId}
                                    courseName={course.course_name_abbreviation}
                                    setData={setData}
                                    submitEdit={submitEdit}
                                    post={post}
                                    getEnrollmentCourseSection={refetch}
                                    sectionsLocked={sectionsLocked}
                                    showLockError={showLockError}
                                    setIsDownloading={setIsDownloading}
                                    schoolYearId={schoolYearId}
                                    schoolYear={schoolYear}
                                    allowEnrollment={allowEnrollment}
                                    viewOnly={viewOnly}
                                />
                            </CardContent>
                        </Card>
                    ))}
                </div>
            ) : (
                <p className="text-gray-500">No year levels found.</p>
            )}

            {/* Dialog Component (Outside of the Map Loop) */}
            <AddNewSection isDialogOpen={isDialogOpen}
                setIsDialogOpen={setIsDialogOpen}
                data={data}
                yearLevel={yearLevel}
                handleSubmit={handleSubmit}
                maxStudentsOnChange={maxStudentsOnChange}
                errors={errors}
                processing={processing}
                closeAddingSectionDialog={closeAddingSectionDialog}
            />

            <EnhancedDownloadDialog
                isDownloading={isDownloading}
                setIsDownloading={setIsDownloading}
            />
        </div >
    );
}

EnrollmentCourseSection.layout = (page) => <AuthenticatedLayout title="Sections">{page}</AuthenticatedLayout>;
