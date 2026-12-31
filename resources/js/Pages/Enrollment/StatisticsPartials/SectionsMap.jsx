import { cn } from "@/Lib/Utils";
import { YEARS, countPlaces, isFull } from "./counts";
import { PlacesMeter } from "./PlacesMeter";
import { StatCard } from "./StatCard";

function Section({ name, places, students }) {
    const full = isFull({ places, students });
    const over = students - places;

    return (
        // A long name, such as "E-Working Students", takes the room of two.
        <li className={cn("rounded-lg border px-2 py-2", full && "border-transparent bg-muted", name.length > (full ? 9 : 7) && "col-span-2")}>
            <div className="mb-1.5 flex items-baseline justify-between gap-1">
                <span className={cn("truncate font-semibold", full && "text-muted-foreground")} title={name}>{name}</span>
                <span className={cn("shrink-0 text-xs", full ? "text-muted-foreground" : "font-semibold text-primary")}>
                    {over > 0 ? `${over} over` : full ? "Full" : `${places - students} left`}
                </span>
            </div>
            <PlacesMeter taken={Math.min(students, places)} places={places} className={full ? "bg-muted-foreground/40 [&>*]:bg-transparent" : ""} />
        </li>
    );
}

/** The sections of one program by year level. The ones that still have room stand out. */
export function SectionsMap({ sections }) {
    return (
        <StatCard title="Sections" keys={sections.some(isFull) && "Grey sections are full"}>
            <div className="divide-y border-t text-sm">
                {YEARS.map((year) => {
                    const list = sections.filter((section) => section.year === year.id);
                    const { students, left } = countPlaces(list);

                    return list.length > 0 && (
                        <div key={year.id} className="grid gap-x-3 gap-y-2 py-3 last:pb-0 sm:grid-cols-[112px_minmax(0,1fr)]">
                            <div>
                                <h4 className="font-semibold">{year.name}</h4>
                                <p className="text-[13px] text-muted-foreground">
                                    <span className="after:content-[',_'] sm:block sm:after:content-none">{students.toLocaleString()} {students === 1 ? "student" : "students"}</span>
                                    <span className="sm:block">{left.toLocaleString()} {left === 1 ? "place" : "places"} left</span>
                                </p>
                            </div>
                            <ul className="grid grid-cols-[repeat(auto-fill,minmax(104px,1fr))] content-start gap-2">
                                {list.map((section, index) => <Section key={index} {...section} />)}
                            </ul>
                        </div>
                    );
                })}
            </div>
        </StatCard>
    );
}
