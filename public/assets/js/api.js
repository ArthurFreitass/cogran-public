// Exemplo de consumo da API no mesmo dominio (endpoint deve ser implementado).
export async function requisitar(caminho, opcoes = {}) {
  const resposta = await fetch(`/cogran/public/api/v1${caminho}`, {
    credentials: 'same-origin',
    headers: { 'Accept': 'application/json', ...opcoes.headers },
    ...opcoes,
  });
  const dados = await resposta.json();
  if (!resposta.ok) throw new Error(dados.mensagem || 'Erro na requisicao');
  return dados;
}
