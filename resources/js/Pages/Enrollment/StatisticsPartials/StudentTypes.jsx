import { countTypes } from "./counts";
import { TAKEN } from "./PlacesMeter";
import { StatCard } from "./StatCard";

export function StudentTypes({ programs }) {
    const types = countTypes(programs);
    const most = Math.max(...types.map((type) => type.students), 1);

    return (
        <StatCard title="Student types">
            <dl className="flex flex-1 flex-col justify-between gap-2.5 text-sm tabular-nums">
                {types.map(({ name, students, share }) => (
                    <div key={name} className="grid grid-cols-[76px_minmax(0,1fr)_44px_38px] items-center gap-2.5">
                        <dt>{name}</dt>
                        <dd aria-hidden="true">
                            {students > 0 && <span className={`block h-2.5 rounded-r ${TAKEN}`} style={{ width: `${Math.max((students / most) * 100, 1.5)}%` }} />}
                        </dd>
                        <dd className="text-right font-semibold">{students.toLocaleString()}</dd>
                        <dd className="text-right text-muted-foreground">{students > 0 && share === 0 ? "<1" : share}%</dd>
                    </div>
                ))}
            </dl>
        </StatCard>
    );
}
