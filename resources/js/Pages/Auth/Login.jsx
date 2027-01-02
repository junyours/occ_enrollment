import { Head, Link, useForm } from "@inertiajs/react";
import { AlertCircle, CheckCircle2, Eye, EyeOff, Lock, User } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import CampusBuilding from "@/Components/CampusBuilding";
import { TwoModeToggle } from "@/Components/two-modes-toggle";
import { Button } from "@/Components/ui/button";
import { Checkbox } from "@/Components/ui/checkbox";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { cn } from "@/Lib/Utils";
import OCC_LOGO from "../../../images/OCC_LOGO_OUTLINED.svg";

// The same boxes and icons as on the Forgot password page.
const BOX = "h-12 rounded-lg border-slate-300 bg-white pl-11 text-base shadow-none placeholder:text-slate-400 focus-visible:border-blue-500 focus-visible:ring-blue-500 dark:border-slate-700 dark:bg-slate-900/60 dark:placeholder:text-slate-500 md:text-base lg:h-[52px]";
const BOX_ICON = "pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-slate-400 dark:text-slate-500";
const WRONG_BOX = "border-red-500 focus-visible:border-red-500 focus-visible:ring-red-500 dark:border-red-500";

// A light blue glow in two corners of the form side.
const GLOW = "bg-[#fcfdff] bg-[radial-gradient(80%_60%_at_100%_100%,rgba(37,99,235,0.13),transparent_70%),radial-gradient(70%_45%_at_0%_0%,rgba(37,99,235,0.07),transparent_70%)] dark:bg-slate-950 dark:bg-[radial-gradient(80%_60%_at_100%_100%,rgba(37,99,235,0.2),transparent_70%),radial-gradient(70%_45%_at_0%_0%,rgba(37,99,235,0.1),transparent_70%)]";

// The first letters of the name are a little bigger, so O C C stands out without a colour of its own.
const INITIAL = "inline-block first-letter:text-[1.25em] first-letter:leading-[0]";

/** Under a box that is still empty. */
function Problem({ id, children }) {
    if (!children) return null;

    return <p id={id} role="alert" className="text-sm text-red-600 dark:text-red-400">{children}</p>;
}

// `errors` is what the SIS answered. It also comes with the page, when it signed somebody out by itself.
export default function Login({ status, errors = {} }) {
    const { data, setData, post, processing } = useForm({
        user_id_no: "",
        password: "",
        remember: false,
    });
    const [showPassword, setShowPassword] = useState(false);
    // The boxes that were empty at the last try, or null when the SIS has answered since.
    const [missing, setMissing] = useState(null);
    const refusal = !missing && (errors.user_id_no || errors.password);
    const idBox = useRef(null);
    const passwordBox = useRef(null);

    useEffect(() => {
        // Ready to type on a computer. On a phone this would open the keyboard over the page.
        if (window.matchMedia("(pointer: fine)").matches) idBox.current?.focus();
    }, []);

    const change = (field) => (event) => {
        setData(field, event.target.value);
        setMissing((now) => now && { ...now, [field]: undefined });
        // Most people who sign in are students: their dashboard is fetched while they type.
        import("@/Pages/StudentDashboard/Dashboard").catch(() => {});
    };

    // Back to the box that needs fixing, with its text selected so typing replaces it.
    const goToProblem = (problems) => {
        const box = (problems.user_id_no ? idBox : passwordBox).current;
        box?.focus();
        box?.select();
    };

    const submit = (event) => {
        event.preventDefault();

        const empty = {};
        if (!data.user_id_no.trim()) empty.user_id_no = "Enter your ID number.";
        if (!data.password) empty.password = "Enter your password.";

        if (Object.keys(empty).length > 0) {
            setMissing(empty);
            goToProblem(empty);
            return;
        }

        post(route("login"), {
            onError: (problems) => {
                setMissing(null);
                goToProblem(problems);
            },
        });
    };

    return (
        <div className="relative flex min-h-svh flex-col bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100 lg:grid lg:grid-cols-[minmax(0,1fr)_clamp(460px,40%,680px)]">
            <Head title="Sign in" />

            {/* On the navy header on a phone, beside the form on a computer. */}
            {/* On a phone it lights up only while pressed: a hover colour would stay on after the tap. */}
            <TwoModeToggle className="absolute right-4 top-3.5 z-10 h-11 w-11 border-white/25 bg-transparent text-white shadow-none hover:bg-transparent hover:text-white active:bg-white/10 lg:right-5 lg:top-5 lg:border-slate-200 lg:text-slate-900 lg:hover:bg-slate-100 lg:hover:text-slate-900 lg:dark:border-slate-800 lg:dark:text-slate-100 lg:dark:hover:bg-slate-900 lg:dark:hover:text-slate-100" />

            {/* The school's side: blue in both modes, a little darker in dark mode, with light from the top right. On a computer it stays in place when a small window has to scroll the form. */}
            <section className="relative flex min-h-[38svh] flex-col items-center justify-center overflow-hidden bg-[radial-gradient(110%_100%_at_85%_0%,#0d55b8,#033a87_42%,#02296a_70%,#011c47)] px-6 pb-[60px] pt-6 text-center text-white dark:bg-[radial-gradient(110%_100%_at_85%_0%,#0a4597,#032f74_42%,#022255_70%,#01163a)] lg:sticky lg:top-0 lg:h-svh lg:min-h-0 lg:items-start lg:justify-end lg:p-[clamp(40px,4.5vw,80px)] lg:text-left">
                {/* On a phone the whole building, moved down until the form covers its fence and ground. */}
                <CampusBuilding className="absolute bottom-0 left-1/2 w-[112%] max-w-[680px] -translate-x-1/2 translate-y-[calc(25%-28px)] opacity-[0.16] lg:hidden" />
                {/* As in the mobile app: on a phone the building fades into the dark near the form, so the white form looks like it's in front. In dark mode the form is darker than the blue and stands out by itself. */}
                <div className="absolute inset-x-0 bottom-0 h-[62%] bg-[linear-gradient(to_top,rgba(0,10,34,0.8)_14%,rgba(0,10,34,0.4)_45%,rgba(0,10,34,0))] dark:hidden lg:hidden" />
                <CampusBuilding closeUp className="absolute inset-0 hidden h-full w-full opacity-[0.24] lg:block" />
                {/* Darker behind the name, so the lines don't cut through its letters. */}
                <div className="absolute inset-0 hidden bg-[linear-gradient(to_top_right,#011c47_10%,transparent_55%)] dark:bg-[linear-gradient(to_top_right,#01163a_10%,transparent_55%)] lg:block" />

                {/* With a white line around it: the shield's own edge is navy and disappears on this blue. */}
                <img src={OCC_LOGO} alt="OCC logo" draggable="false" className="relative mb-3 h-[92px] w-auto lg:mb-6 lg:h-[clamp(84px,7vw,124px)]" />
                <p className="relative text-[clamp(21px,6.9vw,24px)] font-bold leading-8 tracking-tight lg:max-w-[10ch] lg:text-[clamp(40px,4.1vw,72px)] lg:leading-[1.12]">
                    <span className={INITIAL}>Opol</span> <span className={INITIAL}>Community</span> <span className={INITIAL}>College</span>
                </p>
                <p className="relative mt-0.5 text-[15px] text-[#c9d6ee] lg:mt-4 lg:text-[clamp(17px,1.45vw,24px)]">Student Information System</p>
            </section>

            {/* A sheet over the school's side: from below on a phone, from the right on a computer. */}
            <main className={`relative -mt-7 flex flex-1 flex-col items-center rounded-t-[28px] px-6 pb-6 pt-8 shadow-[0_-14px_40px_rgba(1,20,55,0.35)] lg:-ml-10 lg:mt-0 lg:rounded-l-[40px] lg:rounded-tr-none lg:px-10 lg:pt-10 lg:shadow-[-30px_0_70px_rgba(1,20,55,0.35)] ${GLOW}`}>
                <form onSubmit={submit} noValidate aria-busy={processing} className="grid w-full max-w-[380px] gap-5 lg:my-auto lg:max-w-[440px] lg:gap-[22px]">
                    <div className="lg:mb-1.5">
                        <h1 className="text-2xl font-bold tracking-tight lg:text-4xl lg:leading-[1.15] lg:tracking-[-0.035em]">Sign in</h1>
                        <p className="mt-1.5 text-[15px] text-slate-600 dark:text-slate-400 lg:mt-2 lg:text-base">Use your SIS ID number and password.</p>
                    </div>

                    {status && (
                        <div role="status" className="flex items-start gap-2.5 rounded-lg border border-green-200 bg-green-50 p-3 text-sm leading-6 text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-300">
                            <CheckCircle2 className="mt-1 h-4 w-4 shrink-0" aria-hidden="true" />
                            <p>{status}</p>
                        </div>
                    )}

                    {/* The same red box as on the Forgot password page. It stays until the next try, so the form does not move while they type. */}
                    {refusal && (
                        <div id="refusal" role="alert" className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm leading-6 text-red-700 dark:border-red-900/60 dark:bg-red-950/20 dark:text-red-400">
                            <AlertCircle className="mt-1 h-4 w-4 shrink-0" aria-hidden="true" />
                            <p>{refusal}</p>
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="user_id_no" className="leading-5">ID number</Label>
                        <div className="relative">
                            <User className={BOX_ICON} aria-hidden="true" />
                            <Input
                                ref={idBox}
                                id="user_id_no"
                                name="user_id_no"
                                value={data.user_id_no}
                                onChange={change("user_id_no")}
                                placeholder="2026-1-12345 or FAC-12345"
                                autoComplete="username"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                aria-invalid={Boolean(missing?.user_id_no || (refusal && errors.user_id_no))}
                                aria-describedby={missing?.user_id_no ? "user_id_no-problem" : refusal ? "refusal" : undefined}
                                className={cn(BOX, missing?.user_id_no && WRONG_BOX)}
                            />
                        </div>
                        <Problem id="user_id_no-problem">{missing?.user_id_no}</Problem>
                    </div>

                    <div className="relative grid gap-2">
                        <Label htmlFor="password" className="leading-5">Password</Label>
                        <div className="relative">
                            <Lock className={BOX_ICON} aria-hidden="true" />
                            <Input
                                ref={passwordBox}
                                id="password"
                                name="password"
                                type={showPassword ? "text" : "password"}
                                value={data.password}
                                onChange={change("password")}
                                autoComplete="current-password"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                aria-invalid={Boolean(missing?.password || (refusal && errors.password))}
                                aria-describedby={missing?.password ? "password-problem" : refusal ? "refusal" : undefined}
                                // Edge adds an eye button of its own.
                                className={cn(BOX, "pr-12 [&::-ms-reveal]:hidden", missing?.password && WRONG_BOX)}
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword(!showPassword)}
                                aria-label={showPassword ? "Hide password" : "Show password"}
                                className="absolute right-0.5 top-0.5 flex h-11 w-11 items-center justify-center rounded-md text-slate-500 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-400 dark:hover:text-slate-100 lg:right-1 lg:top-1"
                            >
                                {/* The eye shows how the password is now, not what a tap does. */}
                                {showPassword ? <Eye className="h-5 w-5" aria-hidden="true" /> : <EyeOff className="h-5 w-5" aria-hidden="true" />}
                            </button>
                        </div>
                        <Problem id="password-problem">{missing?.password}</Problem>
                        {/* Drawn beside the label, but after the password here, so Tab goes from the ID number to the password. */}
                        <Link
                            href={route("password.request")}
                            className="absolute -top-3 right-0 rounded-sm py-3 text-sm font-semibold leading-5 text-blue-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400"
                        >
                            Forgot password?
                        </Link>
                    </div>

                    <div className="-my-3 flex items-center gap-2.5">
                        <Checkbox
                            id="remember"
                            checked={data.remember}
                            onCheckedChange={(checked) => setData("remember", checked === true)}
                            className="h-[18px] w-[18px] rounded-[5px] border-slate-400 shadow-none focus-visible:ring-2 focus-visible:ring-blue-500 data-[state=checked]:border-blue-600 data-[state=checked]:bg-blue-600 data-[state=checked]:text-white dark:border-slate-500"
                        />
                        <Label htmlFor="remember" className="cursor-pointer select-none py-3 leading-5">Keep me signed in</Label>
                    </div>

                    <Button type="submit" disabled={processing} className="h-12 w-full rounded-lg bg-blue-600 text-base font-semibold text-white shadow-none hover:bg-blue-700 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950 lg:h-[52px]">
                        {processing ? "Signing in…" : "Sign in"}
                    </Button>

                    <p className="text-balance border-slate-200 text-center text-sm leading-5 text-slate-600 dark:border-slate-800 dark:text-slate-400 lg:border-t lg:pt-5 lg:text-left lg:leading-6">
                        <span className="block font-semibold text-slate-900 dark:text-slate-100 lg:inline">Can’t sign in?</span> Contact the CICT office with your school ID.
                    </p>
                </form>

                <footer className="mt-auto pt-4 text-center text-xs text-slate-500 dark:text-slate-400 lg:mt-0 lg:pt-5">
                    © {new Date().getFullYear()} Opol Community College
                </footer>
            </main>
        </div>
    );
}
