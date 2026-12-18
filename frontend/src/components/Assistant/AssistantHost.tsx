import { useMatch } from 'react-router-dom';
import { AssistantPanel } from './AssistantPanel';

/** Widget assistant IA flottant — portail sur document.body (shell authentifié). */
export function AssistantHost() {
  return useMatch('/chat/*') ? null : <AssistantPanel />;
}
