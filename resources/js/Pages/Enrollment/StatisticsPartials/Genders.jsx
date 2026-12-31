import { cn } from "@/Lib/Utils";
import { countGenders, percent } from "./counts";
import { StatCard } from "./StatCard";

// The same in every theme. People who are colour-blind can tell them apart too.
const MALE = "bg-[#2563eb]";
const FEMALE = "bg-[#db4a94]";
const ROW = "grid grid-cols-[60px_minmax(0,1fr)_48px_62px] items-center gap-2";

function Row({ name, male, female, most, className }) {
    return (
        <tr className={cn(ROW, className)}>
            <th scope="row" className="text-left font-normal">{name}</th>
            <td aria-hidden="true" className="flex h-2.5 gap-0.5">
                {male > 0 && <span className={cn("h-full last:rounded-r", MALE)} style={{ width: `${(male / most) * 100}%` }} />}
                {female > 0 && <span className={cn("h-full rounded-r", FEMALE)} style={{ width: `${(female / most) * 100}%` }} />}
            </td>
            <td className="text-right font-semibold">{male.toLocaleString()}</td>
            <td className="text-right font-semibold">{female.toLocaleString()}</td>
        </tr>
    );
}

export function Genders({ programs }) {
    const { years, all } = countGenders(programs);
    const total = all.male + all.female;
    const most = Math.max(...years.map((year) => year.male + year.female), 1);
    const maleShare = percent(all.male, total);

    return (
        <StatCard title="Male and female">
            <table className="block text-sm tabular-nums">
                <thead className="block text-xs text-muted-foreground">
                    <tr className={ROW}>
                        <td className="col-span-2" />
                        {[["Male", MALE], ["Female", FEMALE]].map(([name, colour]) => (
                            <th key={name} scope="col" className="flex items-center justify-end gap-1.5 font-normal">
                                <span aria-hidden="true" className={cn("size-2.5 shrink-0 rounded-[3px]", colour)} />{name}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="mt-2.5 block space-y-2.5">
                    {years.map((year) => <Row key={year.id} {...year} most={most} />)}
                </tbody>
                <tfoot className="mt-2.5 block border-t pt-2.5 [&_th]:font-semibold">
                    <Row name="All" {...all} most={total || 1} />
                    <tr className={cn(ROW, "text-[13px] text-muted-foreground")}>
                        <td className="col-span-2" />
                        <td className="text-right">{maleShare}%</td>
                        <td className="text-right">{total ? 100 - maleShare : 0}%</td>
                    </tr>
                </tfoot>
            </table>
        </StatCard>
    );
}
