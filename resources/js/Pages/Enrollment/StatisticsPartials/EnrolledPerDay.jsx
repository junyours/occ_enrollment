import { Bar, BarChart, CartesianGrid, LabelList, XAxis, YAxis } from "recharts";
import { ChartContainer, ChartTooltip } from "@/Components/ui/chart";
import { axisTicks, busiestDay, countPerDay, showDate } from "./counts";
import { StatCard } from "./StatCard";
import { TooltipBox } from "./TooltipBox";

const ROOM = 90; // What "297 on Jul 27" needs beside a bar.

/** Names the busiest day above its bar, and keeps the words inside the chart. */
function BusiestDay({ index, x, y, width, busiest, chartWidth }) {
    if (index !== busiest.index) return null;

    const centre = x + width / 2;
    const [anchor, at] = centre < ROOM ? ["start", x] : centre > chartWidth - ROOM / 2 ? ["end", x + width] : ["middle", centre];

    return (
        <text x={at} y={y - 7} textAnchor={anchor} className="fill-foreground text-xs font-semibold">
            {busiest.students.toLocaleString()} on {showDate(busiest.date)}
        </text>
    );
}

export function EnrolledPerDay({ programs, every }) {
    const { days, later } = countPerDay(programs, every);
    const busiest = busiestDay(programs);
    const ticks = axisTicks(busiest.students);

    return (
        <StatCard title="Enrolled per day" keys={later > 0 && `${later.toLocaleString()} more after ${showDate(days.at(-1).date)}`}>
            <ChartContainer config={{}} className="aspect-auto h-[230px] w-full text-primary">
                <BarChart data={days} margin={{ top: 22, right: 6, left: 0, bottom: 0 }} barCategoryGap={1}>
                    <CartesianGrid vertical={false} />
                    <YAxis width={38} tickLine={false} axisLine={false} ticks={ticks} domain={[0, ticks.at(-1)]} tickFormatter={(value) => value.toLocaleString()} />
                    <XAxis
                        dataKey="date" tickLine={false} axisLine={false} tickMargin={8} fontSize={12}
                        interval="equidistantPreserveStart" minTickGap={28} tickFormatter={(date) => showDate(date)}
                    />
                    <ChartTooltip
                        content={({ active, payload }) => active && payload?.[0] && (
                            <TooltipBox title={showDate(payload[0].payload.date, { weekday: "short", month: "short", day: "numeric" })}>
                                <p><b>{payload[0].payload.students.toLocaleString()}</b> enrolled</p>
                            </TooltipBox>
                        )}
                    />
                    <Bar dataKey="students" fill="currentColor" maxBarSize={24} radius={[2, 2, 0, 0]} animationDuration={500}>
                        <LabelList content={({ index, x, y, width, viewBox }) => (
                            <BusiestDay
                                {...{ index, x, y, width }}
                                busiest={{ ...busiest, index: days.findIndex((day) => day.date === busiest.date) }}
                                chartWidth={viewBox?.chartWidth ?? Infinity}
                            />
                        )} />
                    </Bar>
                </BarChart>
            </ChartContainer>
        </StatCard>
    );
}
