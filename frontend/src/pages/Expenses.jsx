import api from '../api';
import ExpensesPanel from '../components/ExpensesPanel';
import { Loading, PageHead, useLoad } from '../components/ui';

export default function Expenses() {
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  return (
    <>
      <PageHead title="Maintenance expenses" sub="Every repair and running cost, tagged so you can see where money goes." />
      {!buildings ? <Loading /> : <ExpensesPanel buildings={buildings} />}
    </>
  );
}
