import { useEffect } from "react";
import { usePage } from "@inertiajs/react";
import { semesterList } from "@/Lib/schoolYears";
import { Skeleton } from "@/Components/ui/skeleton";
import { useSidebar } from "@/Components/ui/sidebar";
import { SemesterSwitch } from "./SemesterSwitch";
import { useSchoolYearStore } from "./useSchoolYearStore";

/** These roles switch semesters in the menu, and their pages follow useSchoolYearStore. */
const SCHOOL_YEAR_ROLES = new Set([
    "gened_coordinator",
    "nstp_director",
    "cwts_evaluator",
    "rotc_evaluator",
    "lts_evaluator",
    "academic_dean",
]);

export const followsSchoolYear = (user) => SCHOOL_YEAR_ROLES.has(user.user_role);

// For this tab only, and by person: someone else may sign in next.
const rememberedKey = (user) => `semester-${user.id}`;

/**
 * Loads the semesters. It can't wait for the switch itself: on a phone, or with the menu shrunk
 * to icons, the switch isn't there yet and the page would stay empty.
 */
export function useSchoolYearStart() {
    const { user } = usePage().props.auth;
    const initializeSchoolYears = useSchoolYearStore((state) => state.initializeSchoolYears);
    const follows = followsSchoolYear(user);

    useEffect(() => {
        if (follows) initializeSchoolYears(Number(sessionStorage.getItem(rememberedKey(user))));
    }, [follows, user.id]);
}

/** The same box as in the enrollment menu, for pages that follow the store instead of the address. */
export function SchoolYearSwitch() {
    const { user } = usePage().props.auth;
    const { setOpenMobile } = useSidebar();
    const { schoolYears, selectedSchoolYearEntry, isLoaded, openOn } = useSchoolYearStore();
    const semesters = semesterList(schoolYears);
    const chosen = semesters.find(({ id }) => id === selectedSchoolYearEntry?.id);

    if (!chosen) return isLoaded ? null : <Skeleton className="mx-1 h-[62px] rounded-lg" />;

    function choose(semester) {
        openOn(semester);
        // The current one is not remembered: once it changes, the pages start on the next one.
        if (semester.status === "current") sessionStorage.removeItem(rememberedKey(user));
        else sessionStorage.setItem(rememberedKey(user), semester.id);
        setOpenMobile(false);
    }

    return <SemesterSwitch title="Semester" semester={chosen} semesters={semesters} onChoose={choose} />;
}
