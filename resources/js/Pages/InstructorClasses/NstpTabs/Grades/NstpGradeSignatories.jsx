import SignatureCard from '../../ClassComponents/GradePartials/SignatureCard'
import { useQuery } from '@tanstack/react-query'
import axios from 'axios'
import { signatureName } from '@/Lib/InfoUtils'

export default function NstpGradeSignatories({ faculty }) {

    const {
        data: nstpDirector,
        isLoading,
    } = useQuery({
        queryKey: ['nstp-director-name'],
        queryFn: async () => {
            const res = await axios.post(
                route('nstp-director-name')
            )
            return res.data
        },
        staleTime: 5 * 60 * 1000,
    })

    if (isLoading || !nstpDirector) return null

    return (
        <SignatureCard
            signatures={[
                { label: 'Submitted by:', name: faculty, title: 'Instructor' },
                { label: 'Checked by:', name: signatureName(nstpDirector), title: 'NSTP Director' },
                { label: 'Acknowledged by:', name: 'BERNADETH T. NACUA', title: 'Registrar 1' },
            ]}
        />
    )
}
