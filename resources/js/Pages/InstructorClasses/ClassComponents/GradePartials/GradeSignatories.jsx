import { signatureName } from '@/Lib/InfoUtils'
import { usePage } from '@inertiajs/react'
import { useQuery } from '@tanstack/react-query'
import axios from 'axios'
import SignatureCard from './SignatureCard'

function GradeSignatories({ yearSectionSubjectsId }) {
    const { user } = usePage().props.auth

    const {
        data: checker,
        isLoading,
    } = useQuery({
        queryKey: ['program-head-name', yearSectionSubjectsId],
        queryFn: async () => {
            const res = await axios.post(
                route('program-head-name', yearSectionSubjectsId)
            )
            return res.data
        },
        enabled: !!yearSectionSubjectsId,
    })

    if (isLoading || !checker) return null

    return (
        <SignatureCard
            signatures={[
                { label: 'Submitted by:', name: signatureName(user), title: 'Instructor' },
                // A department can have no program head: leave the line blank to sign on.
                { label: 'Checked by:', name: signatureName(checker), title: checker.title },
                { label: 'Acknowledged by:', name: 'BERNADETH T. NACUA', title: 'Registrar 1' },
            ]}
        />
    )
}

export default GradeSignatories