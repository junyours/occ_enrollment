import { FileDown, ImageDown, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';

/**
 * The bar above the schedules of a section, the rooms, the faculty or the subjects: as a
 * list or a timetable, a filter (`children`), the downloads and the colors. What does not
 * fit goes on the next line. While pictures are made, `imageProgress` is what their button says.
 */
export default function ScheduleBar({ scheduleType, setScheduleType, colorful, setColorful, onExcel, onImage, imageProgress, children }) {
    return (
        <Card className="w-full">
            <CardContent className="flex flex-wrap items-center gap-2 p-2">
                <Tabs value={scheduleType} onValueChange={setScheduleType} className="max-sm:w-full">
                    <TabsList className="grid grid-cols-2 max-sm:h-11">
                        <TabsTrigger value="tabular" className="max-sm:h-full sm:w-28">Tabular</TabsTrigger>
                        <TabsTrigger value="timetable" className="max-sm:h-full sm:w-28">Timetable</TabsTrigger>
                    </TabsList>
                </Tabs>

                {children}

                {onExcel && (
                    <Button type="button" onClick={onExcel} className="bg-green-600 text-white hover:bg-green-500 max-sm:h-11 max-sm:flex-1">
                        <FileDown aria-hidden="true" /> Excel
                    </Button>
                )}
                {onImage && (
                    <Button type="button" onClick={onImage} disabled={!!imageProgress} className="bg-blue-700 text-white hover:bg-blue-600 max-sm:h-11 max-sm:flex-1">
                        {imageProgress ? <Loader2 className="animate-spin" aria-hidden="true" /> : <ImageDown aria-hidden="true" />}
                        {imageProgress || 'Image'}
                    </Button>
                )}

                {/* Only the timetable has colors. */}
                {setColorful && scheduleType === 'timetable' && (
                    <div className="flex items-center gap-2 px-2 max-sm:h-11">
                        <Switch id="color" checked={colorful} onCheckedChange={setColorful} />
                        <Label htmlFor="color" className="cursor-pointer">Color</Label>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
