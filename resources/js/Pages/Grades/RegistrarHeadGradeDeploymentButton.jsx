import { useState } from 'react'
import { Button } from '@/Components/ui/button'
import { Undo2 } from "lucide-react"
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip'
import { DeployedOn } from './GradeStatusBar'

export default function RegistrarHeadGradeDeploymentButton({ deploy, disabledButton, unDeploy, hold, type, status }) {

    const [undeployOpen, setUndeployOpen] = useState(false)

    // DRAFT
    if (status.status == "draft") return <></>

    // SUBMITTED
    if (status.status == "submitted") return <></>

    // VERIFIED
    if (status.status == "verified") return (
        <div className='flex gap-2'>
            <Button onClick={() => deploy(type)} disabled={disabledButton}>Deploy</Button>
            {/* Leaves them out of "Deploy all", and off their date if they have one. */}
            {!status.held && <Button variant='outline' onClick={() => hold(type)} disabled={disabledButton}>Hold</Button>}
        </div>
    )

    // REJECTED
    if (status.status === "rejected") return <></>

    if (status.status == "deployed") {
        const undeploy = () => {
            setUndeployOpen(false)
            unDeploy(type)
        }

        return (
            <Tooltip open={undeployOpen} onOpenChange={setUndeployOpen}>
                <TooltipTrigger asChild>
                    {/* Phones have no mouse to hold over it, so a tap opens it too. preventDefault: a tooltip closes when clicked. */}
                    <div className='cursor-pointer' onClick={(event) => { event.preventDefault(); setUndeployOpen(true) }}>
                        <DeployedOn at={status.deployed_at} />
                    </div>
                </TooltipTrigger>
                <TooltipContent className='p-0 bg-transparent'>
                    <Button variant='destructive' onClick={undeploy} disabled={disabledButton}>
                        Undeploy <Undo2 className="ml-2 h-4 w-4" />
                    </Button>
                </TooltipContent>
            </Tooltip>
        )
    }

    // Submittable state with loading
    return <></>
}
