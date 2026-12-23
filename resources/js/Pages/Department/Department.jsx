import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { CirclePlus, UserMinus, UserPlus } from 'lucide-react';
import React, { useEffect, useRef, useState } from 'react'
import { Pencil } from 'lucide-react';
import AddDepartment from './AddDepartment';
import AddProgram from './AddProgram';
import AssignDean from './AssignDean';
import RemoveHead from './RemoveHead';
import DepartmentSkeleton from './DepartmentSkeleton';

export default function Department() {
    const [departments, setDepartments] = useState([])

    const [loading, setLoading] = useState(true);
    const [openAddhHead, setOpenAddhHead] = useState(false);
    const [openRemoveHead, setOpenRemoveHead] = useState(false);
    const [openProgram, setOpenProgram] = useState(false);
    const [editingProgram, setEditingProgram] = useState(false);
    const [openDepartment, setOpenDepartment] = useState(false);
    const [program, setProgram] = useState({});

    const [selectedDepartment, setSelectedDepartment] = useState([])
    const [selectedHead, setSelectedHead] = useState(null)
    const [faculties, setFaculties] = useState([])
    const [loadingFaculties, setLoadingFaculties] = useState(false)
    const facultiesRequest = useRef(0)

    const getDepartmentsAndPrograms = async () => {
        await axios.post(route('department.course'))
            .then(response => {
                setDepartments(response.data);
            })
            .finally(() => {
                setLoading(false);
            });
    }

    useEffect(() => {
        getDepartmentsAndPrograms()
    }, []);

    const getDepartmentFaculties = async (id) => {
        // Only the last department opened counts, however late the others answer.
        const request = ++facultiesRequest.current;
        setFaculties([]);
        setLoadingFaculties(true);

        await axios.post(route('department.faculties', { id: id }))
            .then(response => {
                if (request === facultiesRequest.current) setFaculties(response.data)
            })
            .finally(() => {
                if (request === facultiesRequest.current) setLoadingFaculties(false)
            })
    }

    // Loaded again every time: who can be assigned changes when a head is assigned or removed.
    const openAssignHead = (dept) => {
        setSelectedDepartment(dept);
        setOpenAddhHead(true);
        getDepartmentFaculties(dept.id);
    }

    if (loading) return <DepartmentSkeleton />

    return (
        <div className="space-y-8">
            <Head title="Department Overview" />

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {departments.map((dept) => (
                    <Card key={dept.id} className="rounded-2xl border shadow-sm">
                        <CardHeader className="pb-2 border-b">
                            <div className="flex items-start justify-between flex-wrap gap-2">
                                <div>
                                    <h2 className="text-lg font-bold leading-tight">
                                        {dept.department_name}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        ({dept.department_name_abbreviation})
                                    </p>
                                </div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openAssignHead(dept)}
                                    title="Assign Department Head"
                                    aria-label="Assign Head"
                                >
                                    <UserPlus className="mr-1 w-4 h-4" />
                                    Assign Head
                                </Button>
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-4 pt-6">
                            {dept.heads.length > 0 ? (
                                dept.heads.map((head) => (
                                    <div key={head.id} className="flex items-center justify-between gap-2 text-sm">
                                        <div className="min-w-0 break-words">
                                            <span className="text-muted-foreground">Head:</span>{" "}
                                            <span className="font-medium">{head.full_name}</span>
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="shrink-0 text-destructive hover:text-destructive"
                                            onClick={() => {
                                                setSelectedDepartment(dept);
                                                setSelectedHead(head);
                                                setOpenRemoveHead(true);
                                            }}
                                            aria-label={`Remove ${head.full_name} as program head`}
                                        >
                                            <UserMinus className="mr-1 w-4 h-4" />
                                            Remove
                                        </Button>
                                    </div>
                                ))
                            ) : (
                                <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground border border-dashed rounded-md px-4 py-2 bg-muted/30">
                                    <span className="italic">No program head assigned.</span>
                                    <Button
                                        size="sm"
                                        variant="link"
                                        className="h-auto p-0"
                                        onClick={() => openAssignHead(dept)}
                                        aria-label={`Assign a program head to ${dept.department_name}`}
                                    >
                                        Assign one
                                    </Button>
                                </div>
                            )}

                            <div>
                                <h3 className="text-sm font-medium text-muted-foreground mb-1">
                                    Programs Offered:
                                </h3>
                                {dept.course.length > 0 ? (
                                    <div className="flex flex-wrap gap-2">
                                        {dept.course.map((course) => (
                                            <div className='flex gap-2 w-full'>
                                                <div
                                                    key={course.id}
                                                    className="inline-flex items-center gap-2 px-3 py-1.5 border rounded-md bg-muted/60 text-sm hover:bg-muted transition w-full"
                                                >
                                                    <span>{course.course_name} {course.major && ` MAJOR IN ${course.major}`}</span>
                                                </div>
                                                <div className='flex items-center'>
                                                    <Pencil
                                                        onClick={() => {
                                                            setProgram(course);
                                                            setEditingProgram(true);
                                                            setOpenProgram(true);
                                                            setSelectedDepartment(dept);
                                                        }}
                                                        size={14}
                                                        className="text-green-600 cursor-pointer hover:scale-105 transition"
                                                        title="Edit Program"
                                                        aria-label="Edit Program"
                                                    />
                                                </div>
                                            </div >
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-muted-foreground text-sm italic border border-dashed rounded-md px-4 py-2 bg-muted/30">
                                        No programs available for this department.
                                    </p>
                                )}
                            </div>
                        </CardContent>

                        <CardFooter className="flex justify-end pt-3 border-t">
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={() => {
                                    setOpenProgram(true);
                                    setSelectedDepartment(dept);
                                }}
                            >
                                <CirclePlus className="mr-1 h-4 w-4" />
                                Add Program
                            </Button>
                        </CardFooter>
                    </Card>
                ))}
            </div>

            <div className="flex justify-end">
                <Button onClick={() => setOpenDepartment(true)} size="lg">
                    <CirclePlus className="mr-2 h-5 w-5" />
                    Add Department
                </Button>
            </div>

            {/* Modals */}
            <AssignDean
                open={openAddhHead}
                setOpen={setOpenAddhHead}
                department={selectedDepartment}
                faculties={faculties}
                loading={loadingFaculties}
                getDepartmentsAndPrograms={getDepartmentsAndPrograms}
            />

            <RemoveHead
                open={openRemoveHead}
                setOpen={setOpenRemoveHead}
                department={selectedDepartment}
                head={selectedHead}
                getDepartmentsAndPrograms={getDepartmentsAndPrograms}
            />

            <AddProgram
                open={openProgram}
                setOpen={setOpenProgram}
                department={selectedDepartment}
                setDepartment={setSelectedDepartment}
                getDepartmentsAndPrograms={getDepartmentsAndPrograms}
                editing={editingProgram}
                setEditing={setEditingProgram}
                program={program}
            />

            <AddDepartment
                open={openDepartment}
                setOpen={setOpenDepartment}
                getDepartmentsAndPrograms={getDepartmentsAndPrograms}
            />
        </div>

    )
}


Department.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
