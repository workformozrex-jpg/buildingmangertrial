import { useEffect, useState } from 'react';
import api, { errorMessage } from '../api';

/** Offices available right now, from the app (no login needed). */
export function usePublicOffices() {
  const [state, setState] = useState({ data: null, error: '', loading: true });
  useEffect(() => {
    let alive = true;
    api.get('/public/offices')
      .then((r) => alive && setState({ data: r.data, error: '', loading: false }))
      .catch((e) => alive && setState({ data: null, error: errorMessage(e), loading: false }));
    return () => { alive = false; };
  }, []);
  return state;
}

export function usePublicOffice(id) {
  const [state, setState] = useState({ data: null, error: '', loading: true });
  useEffect(() => {
    let alive = true;
    setState({ data: null, error: '', loading: true });
    api.get(`/public/offices/${id}`)
      .then((r) => alive && setState({ data: r.data, error: '', loading: false }))
      .catch((e) => alive && setState({ data: null, error: e?.response?.status === 404 ? 'gone' : errorMessage(e), loading: false }));
    return () => { alive = false; };
  }, [id]);
  return state;
}
