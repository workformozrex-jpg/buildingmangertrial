/** Credit line shown at the bottom of every page. */
export default function PoweredBy({ className = '' }) {
  return (
    <p className={`powered-by ${className}`}>
      Powered by <a href="https://www.textricks.com" target="_blank" rel="noopener noreferrer">Textricks</a>.
    </p>
  );
}
