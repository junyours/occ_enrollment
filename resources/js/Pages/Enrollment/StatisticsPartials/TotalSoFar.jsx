import { Area, CartesianGrid, ComposedChart, Line, XAxis, YAxis } from "recharts";
import { ChartContainer, ChartTooltip } from "@/Components/ui/chart";
import { axisTicks, countSoFar, showDate } from "./counts";
import { Key, TAKEN } from "./PlacesMeter";
import { StatCard } from "./StatCard";
import { TooltipBox } from "./TooltipBox";

const WEEK = 7;

/** A dot where a line ends, and none along the way. */
const lastDot = (day, className) => ({ cx, cy, payload }) => (
    <circle key={payload.day} cx={cx} cy={cy} r={payload.day === day && cy != null ? 4 : 0} strokeWidth={2} className={className} />
);

export function TotalSoFar({ programs, statistics }) {
    const { days, totals, lastDay, end, hasLastYear } = countSoFar(programs, statistics);
    const ticks = axisTicks(Math.max(totals.now, totals.before));

    // In the first two weeks there is not much to see by week.
    const byWeek = end >= 2 * WEEK;
    const dayTicks = days.map(({ day }) => day).filter((day) => !byWeek || day % WEEK === 0);
    const nameTick = (day) => (!byWeek ? `Day ${day + 1}` : day === 0 ? "Start" : `Week ${day / WEEK}`);

    return (
        <StatCard
            title={hasLastYear ? "Total so far, compared with last year" : "Total so far"}
            keys={hasLastYear && (
                <>
                    <Key className={TAKEN}><span><b className="text-foreground">{totals.now.toLocaleString()}</b> this year</span></Key>
                    <Key className="bg-slate-500 dark:bg-slate-400"><span><b className="text-foreground">{totals.before.toLocaleString()}</b> last year</span></Key>
                </>
            )}
        >
            <ChartContainer config={{}} className="aspect-auto h-[230px] w-full text-primary">
                <ComposedChart data={days} margin={{ top: 12, right: 14, left: 0, bottom: 0 }}>
                    <CartesianGrid vertical={false} />
                    <YAxis width={42} tickLine={false} axisLine={false} ticks={ticks} domain={[0, ticks.at(-1)]} tickFormatter={(value) => value.toLocaleString()} />
                    <XAxis
                        dataKey="day" type="number" domain={[0, end]} ticks={dayTicks} tickLine={false} axisLine={false} tickMargin={8} fontSize={12}
                        interval="equidistantPreserveStart" minTickGap={16} tickFormatter={nameTick}
                    />
                    <ChartTooltip
                        content={({ active, payload }) => {
                            const day = active && payload?.[0]?.payload;

                            return day && (
                                <TooltipBox title={`Day ${day.day + 1} of enrollment`}>
                                    {day.now !== null && <p><b>{day.now.toLocaleString()}</b> this year, {showDate(day.date)}{day.nowGoesOn && " and later"}</p>}
                                    {day.before !== null && <p><b>{day.before.toLocaleString()}</b> last year, {showDate(day.lastYearDate)}{day.beforeGoesOn && " and later"}</p>}
                                </TooltipBox>
                            );
                        }}
                    />
                    <Area
                        dataKey="now" type="linear" stroke="currentColor" strokeWidth={2} fill="currentColor" fillOpacity={0.1}
                        dot={lastDot(lastDay, "fill-current stroke-card")} activeDot={{ r: 4 }} animationDuration={500}
                    />
                    {hasLastYear && (
                        <Line
                            dataKey="before" type="linear" strokeWidth={2} className="stroke-slate-500 dark:stroke-slate-400" stroke=""
                            dot={lastDot(end, "fill-slate-500 stroke-card dark:fill-slate-400")} activeDot={{ r: 4, className: "fill-slate-500 dark:fill-slate-400" }}
                            animationDuration={500}
                        />
                    )}
                </ComposedChart>
            </ChartContainer>
        </StatCard>
    );
}
