import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EnrollmentDashboardSelector from '@/Pages/Guest/Enrollment/EnrollmentDashboardSelector';

/** The same numbers as the public enrollment page, with the President's own menu. */
export default function EnrollmentDashboard() {
    return <EnrollmentDashboardSelector />;
}

EnrollmentDashboard.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
