import { Card, CardContent } from '@/Components/ui/card'

/** The names to sign above at the bottom of a printed grade sheet: [{ label, name, title }]. */
export default function SignatureCard({ signatures }) {
    return (
        <Card className="hidden print:block">
            <CardContent className="pt-6">
                <div className="flex justify-between gap-4 text-sm">
                    {signatures.map(({ label, name, title }) => (
                        <div key={label} className="flex min-w-44 flex-auto flex-col text-center">
                            <div className="mb-6">{label}</div>
                            {/* A long name with its letters takes a second line. The lines to sign on stay level. */}
                            <div className="mt-auto flex justify-center">
                                <p className="min-h-6 min-w-44 border-b px-3">{name}</p>
                            </div>
                            <div>{title}</div>
                        </div>
                    ))}
                </div>
            </CardContent>
        </Card>
    )
}
