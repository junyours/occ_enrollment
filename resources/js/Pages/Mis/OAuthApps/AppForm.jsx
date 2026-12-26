import { useState } from "react";
import { ChevronDown, Plus, X } from "lucide-react";
import { Button } from "@/Components/ui/button";
import { Checkbox } from "@/Components/ui/checkbox";
import { Input } from "@/Components/ui/input";
import { Label } from "@/Components/ui/label";
import { Switch } from "@/Components/ui/switch";
import { Textarea } from "@/Components/ui/textarea";

// New apps start with the least: their own name and role, and the
// "allow access?" screen on. MIS turns on more deliberately.
export const emptyApp = {
    name: "",
    description: "",
    homepage_url: "",
    redirect_uris: [""],
    confidential: true,
    scopes: ["profile"],
    allowed_roles: ["student"],
    role_names: {},
    requires_enrollment: true,
    skips_consent: false,
    shared_computers: false,
};

const ROLE_GROUPS = [
    { id: "students", label: "Students" },
    { id: "teaching", label: "Teaching" },
    { id: "offices", label: "Offices" },
    { id: "admin", label: "System admins" },
];

// The theme's rounded corners make a 16px checkbox look like a radio button.
const BOX = "rounded-[4px]";
const PLACEHOLDER = "placeholder:text-muted-foreground/50";
const DESCRIPTION_LIMIT = 500;

function FieldError({ message }) {
    return message ? <p data-field-error className="text-sm text-destructive">{message}</p> : null;
}

/**
 * After a refused save: says what's wrong and brings the first problem into
 * view, since the form is taller than the dialog and the button is at the bottom.
 */
export function showFormErrors(errors, toast) {
    const first = Object.values(errors ?? {})[0];
    toast.error("Couldn't save the app", { description: first ?? "Check the highlighted fields." });
    requestAnimationFrame(() => {
        document.querySelector("[data-field-error]")?.scrollIntoView({ block: "center", behavior: "smooth" });
    });
}

function firstError(errors, prefix) {
    const key = Object.keys(errors).find((k) => k === prefix || k.startsWith(`${prefix}.`));
    return key ? errors[key] : null;
}

function Optional() {
    return <span className="ml-1 text-xs font-normal text-muted-foreground">(optional)</span>;
}

/** A titled part of the form, divided from the one before it. */
function Part({ title, children }) {
    return (
        <section className="space-y-4 border-t pt-5 first:border-t-0 first:pt-0">
            <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</h3>
            {children}
        </section>
    );
}

/**
 * The settings MIS controls for one school app. Shared by "Register app" and the app page.
 */
export default function AppForm({ data, setData, errors, options, creating = false }) {
    const toggle = (field, value) => {
        const current = data[field];
        setData(field, current.includes(value) ? current.filter((v) => v !== value) : [...current, value]);
    };

    // Class lists ("rosters") only make sense with the class IDs ("classes"):
    // turning on rosters turns on classes, and turning off classes turns off rosters.
    const toggleScope = (scope) => {
        const on = !data.scopes.includes(scope);
        let next = on ? [...data.scopes, scope] : data.scopes.filter((s) => s !== scope);
        if (on && scope === "rosters" && !next.includes("classes")) next = [...next, "classes"];
        if (!on && scope === "classes") next = next.filter((s) => s !== "rosters");
        setData("scopes", next);
    };

    const setUri = (index, value) => {
        const next = [...data.redirect_uris];
        next[index] = value;
        setData("redirect_uris", next);
    };

    // Roles, grouped. A group's own box ticks or clears all of it.
    const groupRoles = (group) => options.roles.filter((role) => (role.group ?? "offices") === group);
    const groupState = (group) => {
        const roles = groupRoles(group);
        const ticked = roles.filter((role) => data.allowed_roles.includes(role.value)).length;
        return ticked === 0 ? false : ticked === roles.length ? true : "indeterminate";
    };
    const setGroup = (group, on) => {
        const values = groupRoles(group).map((role) => role.value);
        setData("allowed_roles", on
            ? [...new Set([...data.allowed_roles, ...values])]
            : data.allowed_roles.filter((role) => !values.includes(role)));
    };
    const allStaff = () => {
        const staff = options.roles.filter((role) => role.group !== "students").map((role) => role.value);
        setData("allowed_roles", [...new Set([...data.allowed_roles, ...staff])]);
    };

    const studentsAllowed = data.allowed_roles.includes("student");

    // What the app calls each allowed role (sent as app_role): one lowercase word.
    const roleNames = data.role_names ?? {};
    const allowedRoles = options.roles.filter((role) => data.allowed_roles.includes(role.value));
    const teachingAllowed = allowedRoles.filter((role) => (options.teaching_roles ?? []).includes(role.value));
    const hasNames = Object.values(roleNames).some(Boolean);
    const [namesOpen, setNamesOpen] = useState(false);
    const namesError = firstError(errors, "role_names");
    const showNames = allowedRoles.length > 0 && (namesOpen || hasNames || teachingAllowed.length > 0 || Boolean(namesError));

    const setRoleName = (role, value) => {
        const name = value.toLowerCase().replace(/\s+/g, "_").replace(/[^a-z0-9_]/g, "").slice(0, 30);
        setData("role_names", { ...roleNames, [role]: name });
    };

    const nameTeachers = () => {
        const next = { ...roleNames };
        teachingAllowed.forEach((role) => { next[role.value] = "teacher"; });
        setData("role_names", next);
    };

    const sharesRosters = data.scopes.includes("rosters");
    const descriptionLength = (data.description ?? "").length;

    return (
        <div className="space-y-6">
            <Part title="About the app">
                <div className="space-y-2">
                    <Label htmlFor="app-name">App name</Label>
                    <Input
                        id="app-name"
                        value={data.name}
                        onChange={(e) => setData("name", e.target.value)}
                        placeholder="e.g. OCC Library"
                        className={PLACEHOLDER}
                        maxLength={100}
                    />
                    <p className="text-sm text-muted-foreground">People see this name when they sign in.</p>
                    <FieldError message={errors.name} />
                </div>

                <div className="space-y-2">
                    <div className="flex items-baseline justify-between gap-2">
                        <Label htmlFor="app-description">Description<Optional /></Label>
                        <span className="text-xs tabular-nums text-muted-foreground">{descriptionLength}/{DESCRIPTION_LIMIT}</span>
                    </div>
                    <Textarea
                        id="app-description"
                        value={data.description ?? ""}
                        onChange={(e) => setData("description", e.target.value)}
                        placeholder="e.g. Borrow books and reserve study rooms."
                        maxLength={DESCRIPTION_LIMIT}
                        rows={2}
                        className={`block w-full ${PLACEHOLDER}`}
                    />
                    <FieldError message={errors.description} />
                </div>

                <div className="space-y-2">
                    <Label htmlFor="app-homepage">Website<Optional /></Label>
                    <Input
                        id="app-homepage"
                        value={data.homepage_url ?? ""}
                        onChange={(e) => setData("homepage_url", e.target.value)}
                        placeholder="e.g. https://library.occ.edu.ph"
                        className={PLACEHOLDER}
                    />
                    <FieldError message={errors.homepage_url} />
                </div>
            </Part>

            <Part title="Sign-in">
                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium">Callback URLs</legend>
                    <p className="text-sm text-muted-foreground">
                        Where SIS-OCC may send people back after they sign in. Must match the app exactly. Use https;
                        plain http is only accepted for localhost and .test addresses.
                    </p>
                    <div className="space-y-2">
                        {data.redirect_uris.map((uri, index) => (
                            <div key={index} className="flex gap-2">
                                <Input
                                    aria-label={`Callback URL ${index + 1}`}
                                    value={uri}
                                    onChange={(e) => setUri(index, e.target.value)}
                                    placeholder="e.g. https://library.occ.edu.ph/auth/sis/callback"
                                    className={`font-mono text-sm ${PLACEHOLDER}`}
                                />
                                {data.redirect_uris.length > 1 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Remove callback URL ${index + 1}`}
                                        onClick={() => setData("redirect_uris", data.redirect_uris.filter((_, i) => i !== index))}
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>
                    {data.redirect_uris.length < 5 && (
                        <Button type="button" variant="outline" size="sm" onClick={() => setData("redirect_uris", [...data.redirect_uris, ""])}>
                            <Plus className="mr-1 h-4 w-4" /> Add callback URL
                        </Button>
                    )}
                    <FieldError message={firstError(errors, "redirect_uris")} />
                </fieldset>

                {creating && (
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">How the app runs</legend>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {[
                                { value: true, title: "Has its own server", text: "Gets a client secret. Most web apps." },
                                { value: false, title: "No server", text: "Mobile or browser-only app. No secret; uses PKCE." },
                            ].map((option) => (
                                <label
                                    key={String(option.value)}
                                    className={`flex cursor-pointer gap-3 rounded-md border p-3 text-sm ${data.confidential === option.value ? "border-primary bg-primary/5" : ""}`}
                                >
                                    <input
                                        type="radio"
                                        name="confidential"
                                        className="mt-1"
                                        checked={data.confidential === option.value}
                                        onChange={() => setData("confidential", option.value)}
                                    />
                                    <span>
                                        <span className="block font-medium">{option.title}</span>
                                        <span className="text-muted-foreground">{option.text}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <FieldError message={errors.confidential} />
                    </fieldset>
                )}

                {options.shared_computers && (
                    <div className="flex items-start justify-between gap-4 rounded-md border p-3">
                        <div>
                            <Label htmlFor="shared-computers">Used on shared computers</Label>
                            <p className="text-sm text-muted-foreground">
                                For computer labs, the library or kiosks. SIS-OCC asks for the password every time and
                                doesn't stay signed in, so nobody continues as the person before them.
                            </p>
                        </div>
                        <Switch
                            id="shared-computers"
                            checked={data.shared_computers}
                            onCheckedChange={(value) => setData("shared_computers", value)}
                        />
                    </div>
                )}
                <FieldError message={errors.shared_computers} />
            </Part>

            <Part title="Who can sign in">
                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">Roles</legend>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm text-muted-foreground">SIS-OCC refuses everyone else before the app gets any data.</p>
                        <div className="flex gap-1">
                            <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={allStaff}>All staff</Button>
                            <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={() => setData("allowed_roles", [])}>Clear</Button>
                        </div>
                    </div>

                    <div className="space-y-3">
                        {ROLE_GROUPS.map((group) => {
                            const roles = groupRoles(group.id);
                            if (roles.length === 0) return null;
                            const single = roles.length === 1;

                            return (
                                <div key={group.id} className="rounded-md border p-3">
                                    {single ? (
                                        <label className="flex items-center gap-2 text-sm font-medium">
                                            <Checkbox
                                                className={BOX}
                                                checked={data.allowed_roles.includes(roles[0].value)}
                                                onCheckedChange={() => toggle("allowed_roles", roles[0].value)}
                                            />
                                            {group.label}
                                        </label>
                                    ) : (
                                        <>
                                            <label className="flex items-center gap-2 text-sm font-medium">
                                                <Checkbox
                                                    className={BOX}
                                                    aria-label={`All ${group.label.toLowerCase()}`}
                                                    checked={groupState(group.id)}
                                                    onCheckedChange={() => setGroup(group.id, groupState(group.id) !== true)}
                                                />
                                                {group.label}
                                            </label>
                                            <div className="mt-2 grid grid-cols-1 gap-x-4 gap-y-2 pl-6 sm:grid-cols-2 md:grid-cols-3">
                                                {roles.map((role) => (
                                                    <label key={role.value} className="flex items-center gap-2 text-sm">
                                                        <Checkbox
                                                            className={BOX}
                                                            checked={data.allowed_roles.includes(role.value)}
                                                            onCheckedChange={() => toggle("allowed_roles", role.value)}
                                                        />
                                                        {role.label}
                                                    </label>
                                                ))}
                                            </div>
                                        </>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                    <FieldError message={firstError(errors, "allowed_roles")} />
                </fieldset>

                {studentsAllowed && (
                    <div className="flex items-start justify-between gap-4 rounded-md border p-3">
                        <div>
                            <Label htmlFor="requires-enrollment">Students must be enrolled this semester</Label>
                            <p className="text-sm text-muted-foreground">Checks for an enrollment record in the current school year.</p>
                        </div>
                        <Switch
                            id="requires-enrollment"
                            checked={data.requires_enrollment}
                            onCheckedChange={(value) => setData("requires_enrollment", value)}
                        />
                    </div>
                )}
                <FieldError message={errors.requires_enrollment} />

                {allowedRoles.length > 0 && !showNames && (
                    <button
                        type="button"
                        className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                        onClick={() => setNamesOpen(true)}
                    >
                        <ChevronDown className="h-4 w-4" aria-hidden />
                        Rename roles for this app<Optional />
                    </button>
                )}

                {showNames && (
                    <fieldset className="space-y-3 rounded-md border p-3">
                        <legend className="float-left w-full text-sm font-medium">What the app calls them<Optional /></legend>
                        <div className="clear-both flex flex-wrap items-start justify-between gap-2">
                            <p className="text-sm text-muted-foreground">
                                Sent to the app as <code className="rounded bg-muted px-1 text-xs">app_role</code>.
                                Leave a box empty to send the SIS role.
                            </p>
                            {teachingAllowed.length > 0 && (
                                <Button type="button" variant="outline" size="sm" onClick={nameTeachers}>
                                    Teaching staff → teacher
                                </Button>
                            )}
                        </div>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {allowedRoles.map((role) => (
                                <div key={role.value} className="flex items-center gap-2">
                                    <Label htmlFor={`role-name-${role.value}`} className="w-32 shrink-0 text-sm font-normal">
                                        {role.label}
                                    </Label>
                                    <Input
                                        id={`role-name-${role.value}`}
                                        className={`h-8 ${PLACEHOLDER}`}
                                        value={roleNames[role.value] ?? ""}
                                        placeholder={role.value}
                                        maxLength={30}
                                        onChange={(e) => setRoleName(role.value, e.target.value)}
                                    />
                                </div>
                            ))}
                        </div>
                        <FieldError message={namesError} />
                    </fieldset>
                )}
            </Part>

            <Part title="Data">
                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">What the app can read</legend>
                    <p className="text-sm text-muted-foreground">Grades, attendance, addresses, billing and parents' details are never shared.</p>
                    <div className="space-y-2">
                        {options.scopes.map((scope) => (
                            <label key={scope.id} className="flex items-start gap-2 text-sm">
                                <Checkbox
                                    className={`mt-0.5 ${BOX}`}
                                    checked={data.scopes.includes(scope.id)}
                                    onCheckedChange={() => toggleScope(scope.id)}
                                />
                                <span>
                                    <code className="mr-2 rounded bg-muted px-1.5 py-0.5 text-xs">{scope.id}</code>
                                    {scope.description}
                                    {scope.id === "rosters" && (
                                        <span className="mt-1 block text-xs text-amber-700 dark:text-amber-400">
                                            Shares students' names and ID numbers with this app when a teacher signs in.
                                            Turn on only for apps the school has approved.
                                        </span>
                                    )}
                                </span>
                            </label>
                        ))}
                    </div>
                    <FieldError message={firstError(errors, "scopes")} />
                </fieldset>
            </Part>

            <Part title="Consent">
                <div className="flex items-start justify-between gap-4 rounded-md border p-3">
                    <div>
                        <Label htmlFor="skips-consent">School-owned app</Label>
                        <p className="text-sm text-muted-foreground">
                            Skip the "allow access?" screen. Leave this off for apps run by anyone outside the school.
                        </p>
                        {sharesRosters && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Teachers still see the screen, because this app can read their class lists.
                            </p>
                        )}
                    </div>
                    <Switch
                        id="skips-consent"
                        checked={data.skips_consent}
                        onCheckedChange={(value) => setData("skips_consent", value)}
                    />
                </div>
                <FieldError message={errors.skips_consent} />
            </Part>
        </div>
    );
}
