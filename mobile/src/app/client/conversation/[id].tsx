import { useLocalSearchParams } from 'expo-router';
import { EcranConversation } from '@/components/Messagerie';

/** `texte` : message prérempli (ex. demander d'autres propositions), que le client relit avant d'envoyer. */
export default function ConversationClient() {
  const { id, texte } = useLocalSearchParams<{ id: string; texte?: string }>();
  return <EcranConversation id={id} texteInitial={texte} />;
}
