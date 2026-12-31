<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Brazilian Portuguese language strings.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addrule'] = 'Adicionar regra';
$string['affinityhelpnearest'] = '* **Grupo mais próximo**: cada participante vai para o grupo mais próximo de um endereço do perfil, em linha reta. Quem mais perderia ficando fora dele escolhe primeiro, e duas pessoas são trocadas quando isso encurta os trajetos. Um campo de endereço oferece só esta estratégia.';
$string['affinityhelpnearestwhen'] = '* Um encontro presencial em vários locais de uma cidade, com tantos grupos em cada um quantos ele comporta: **Grupo mais próximo**, com as vagas e o endereço de cada grupo preenchidos.';
$string['affinitynone'] = 'Não agrupar (padrão)';
$string['affinitysection'] = 'Afinidade';
$string['affinitysection_help'] = 'Regras que decidem quem vai para qual grupo, cada uma lendo um campo de perfil, uma coorte, um grupo do curso ou um item de nota do curso. Cada regra segue uma destas estratégias:

* **Manter juntos**: participantes com o mesmo valor vão para o mesmo grupo, divididos só quando as vagas acabam.
* **Manter separados**: participantes com o mesmo valor vão para grupos diferentes enquanto houver grupos suficientes; além disso o valor se repete e a pré-visualização avisa.
* **Equilibrar entre os grupos**: cada valor é distribuído pelos grupos na mesma proporção, de modo que todo grupo recebe mais ou menos o mesmo número de participantes com ele. Com um item de nota, mantém a média de cada grupo próxima da média geral do curso.
* **Grupo adequado**: participantes com certa resposta vão para grupos que têm, ou não têm, certo campo: uma caixa de seleção ou um número dos grupos. **Preferência** coloca todos e avisa; **Obrigatório** deixa sem grupo quem não encontra lugar.{$a->nearest}

Quando usar cada uma:

* Equipes que precisam dividir um local, um turno ou um idioma: **Manter juntos**.
* Um mentor ou um gestor por grupo: **Manter separados**.
* Uma mistura de cidades ou departamentos em todo grupo, ou alguns participantes que precisam de apoio de acessibilidade em cada um: **Equilibrar entre os grupos**.
* Grupos de níveis misturados, pela nota de uma prova ou pelo total do curso: **Equilibrar entre os grupos** com esse item de nota.
* Quem vai de carro, nos locais com estacionamento, e quem vem de outro estado, no local reservado a eles: **Grupo adequado**, *Preferência*.
* Quem precisa de acesso sem degraus: **Grupo adequado**, *Obrigatório*.{$a->nearestwhen}

**Exemplo**: 30 participantes de Fortaleza e 8 grupos, quatro deles já com 4 membros. **Manter separados** coloca um em cada grupo e depois manda o restante para os grupos mais vazios, que terminam com 6 cada contra 1 ou 2 nos outros; **Equilibrar entre os grupos** coloca 4 em seis grupos e 3 nos outros dois.

A ordem das regras é a prioridade delas: quando duas discordam, prevalece a de cima. Nenhuma regra ultrapassa as vagas de um grupo. Em **Grupo adequado**, um campo de número diz quantas pessoas o grupo atende, contando os membros que ele já tem. Um item de nota oferece só **Equilibrar entre os grupos**, aparece só para quem pode ver todas as notas do curso, inclusive as ocultas, e coloca por último os participantes sem nota.';
$string['allocationsection'] = 'Alocação';
$string['appliedsummary'] = 'Distribuição aplicada: {$a->added} participações em {$a->groups} grupos.';
$string['applyaborted'] = 'A distribuição em segundo plano parou antes de terminar: inscrições ou grupos mudaram, ou o plugin foi atualizado, depois da pré-visualização. Participações gravadas: {$a}. Pré-visualize e aplique a distribuição novamente.';
$string['applydistribution'] = 'Aplicar distribuição';
$string['applyfinished'] = 'A distribuição foi concluída. Confira o resultado na página de grupos.';
$string['applyfootnote'] = 'Volumes grandes são aplicados em segundo plano com barra de progresso.';
$string['applymessagerefused'] = 'Distribuição de participantes NÃO aplicada';
$string['applymessagerefusedbody'] = 'A execução em segundo plano parou sem gravar mais nada: você não pode mais aplicar esta distribuição neste curso, ou uma das regras, o papel ou a coorte dela não está mais disponível para você.';
$string['applymessagestale'] = 'Distribuição de participantes NÃO aplicada';
$string['applymessagestalebody'] = 'Inscrições ou grupos mudaram, ou o plugin foi atualizado, entre a sua pré-visualização e a execução em segundo plano; nada foi gravado. Pré-visualize e aplique a distribuição novamente.';
$string['applymessagestalepartialbody'] = 'Inscrições ou grupos mudaram, ou o plugin foi atualizado, entre a sua pré-visualização e a execução em segundo plano, então a execução parou. {$a} participações gravadas por uma tentativa anterior e interrompida desta execução foram mantidas, e os demais participantes não foram distribuídos. Pré-visualize e aplique a distribuição novamente.';
$string['applymessagesuccess'] = 'Distribuição de participantes aplicada';
$string['applymessagesuccessbody'] = 'A distribuição em segundo plano terminou: {$a->added} participações em {$a->groups} grupos.';
$string['applyprogress'] = 'Gravando participações nos grupos';
$string['applyrunning'] = 'A distribuição está sendo aplicada em segundo plano. Você pode sair desta página; as participações continuam sendo gravadas.';
$string['applyshort'] = 'Aplicar';
$string['applyunfinished'] = 'A distribuição mais recente não terminou, e não resta nenhuma tarefa em segundo plano para concluí-la. Algumas participações podem já ter sido gravadas. Confira a página de grupos e inicie a partir dela uma nova distribuição para alocar os participantes restantes.';
$string['auditallgroups'] = 'Todos os grupos desta execução';
$string['auditby'] = 'Aplicada por';
$string['auditclearfilters'] = 'Limpar filtros';
$string['auditcountergroups'] = 'Mostrando {$a->shown} de {$a->total} grupos · {$a->members} participantes';
$string['auditcountergroupsrange'] = 'Mostrando {$a->from} a {$a->to} de {$a->total} grupos · {$a->members} participantes';
$string['auditcountermembers'] = 'Mostrando {$a->shown} de {$a->total} participantes';
$string['auditcountermembersrange'] = 'Mostrando {$a->from} a {$a->to} de {$a->total} participantes';
$string['auditgroupdeleted'] = 'grupo excluído depois';
$string['auditlog'] = 'Log de distribuições';
$string['auditmaskedcohortlabel'] = 'Uma coorte oculta para você';
$string['auditmaskedgrouplabel'] = 'Um grupo oculto para você';
$string['auditmaskedvalue'] = 'valor oculto para você';
$string['auditmeta'] = 'seed {$a->seed} · plugin {$a->version} · {$a->written} de {$a->total} participações gravadas';
$string['auditnogroup'] = 'Sem grupo';
$string['auditnomatches'] = 'Nenhum grupo ou participante desta execução corresponde à pesquisa atual.';
$string['auditnoruns'] = 'Nenhuma distribuição foi aplicada neste curso ainda.';
$string['auditoutcomefailed'] = 'falhou';
$string['auditoutcomeplanned'] = 'planejada';
$string['auditoutcomeskipped'] = 'sem escrita necessária';
$string['auditoutcomeunassigned'] = 'sem vaga';
$string['auditoutcomewritten'] = 'gravada';
$string['auditremoved'] = 'Usuário excluído ou anonimizado';
$string['auditrestored'] = 'Restaurado de backup';
$string['auditretentiondays'] = 'Retenção do log de auditoria (dias)';
$string['auditretentiondays_desc'] = 'Execuções de distribuição mais antigas do que isso são apagadas por uma tarefa agendada diária. 0 mantém o log para sempre.';
$string['auditrules'] = 'Regras aplicadas (rótulos da época)';
$string['auditrun'] = 'Execução de {$a}';
$string['auditsearchgroup'] = 'Pesquisar grupos';
$string['auditsearchparticipant'] = 'Pesquisar participantes';
$string['auditshowmoremembers'] = 'Mostrar mais {$a}';
$string['auditsnapshotnote'] = 'Fotografia: tudo abaixo mostra os dados como estavam no momento da aplicação. Mudanças posteriores em perfis, coortes ou grupos não alteram este registro.';
$string['auditstatus'] = 'Status';
$string['auditstatusaborted'] = 'Abortada';
$string['auditstatuscompleted'] = 'Concluída';
$string['auditstatuspartial'] = 'Parcial';
$string['auditstatuspending'] = 'Pendente';
$string['auditwhen'] = 'Quando';
$string['auditwhy'] = 'Por que aqui?';
$string['auditwhyapart'] = 'Regra {$a->index} · Manter separados · {$a->label}: separado(a) de {$a->others}.';
$string['auditwhyapartsame'] = 'Regra {$a->index} · Manter separados · {$a->label}: divide o grupo com {$a->others}.';
$string['auditwhybalance'] = 'Regra {$a->index} · Equilibrar entre os grupos · {$a->label}: valor "{$a->value}" — {$a->count} neste grupo, ideal {$a->ideal}.';
$string['auditwhybalancegrade'] = 'Regra {$a->index} · Equilibrar entre os grupos · {$a->label}: nota {$a->value} — média do grupo {$a->average}, média geral {$a->overall}.';
$string['auditwhymasked'] = 'Regra {$a->index} · {$a->label}: valor oculto para você.';
$string['auditwhynearest'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: aloca pela distância quem pôde ser medido. O registro não tem uma distância para mostrar a você sobre este participante.';
$string['auditwhynearestfirst'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: este grupo fica a {$a->distance} {$a->from}, e nenhum outro fica mais perto.';
$string['auditwhynearestfirstcoarse'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: nenhum outro grupo fica mais perto.';
$string['auditwhynearestnoarrival'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: o endereço fica longe de todos os grupos e a regra não tem um ponto de chegada localizado para ele, então a distância não contou.';
$string['auditwhynearestnogroup'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: este grupo não tem endereço localizado, então conta como o mais distante.';
$string['auditwhynearestnowhere'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: o endereço não tem localização conhecida, então a distância não contou.';
$string['auditwhynearestplace'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: este grupo fica a {$a->distance} {$a->from}, o {$a->place}º em ordem de distância.';
$string['auditwhynearestplacecoarse'] = 'Regra {$a->index} · Grupo mais próximo · {$a->label}: este grupo é o {$a->place}º em ordem de distância.';
$string['auditwhynone'] = 'Nenhuma regra restringiu este participante.';
$string['auditwhysuited'] = 'Regra {$a->index} ({$a->label}): vai para {$a->groups}, e este é um deles.';
$string['auditwhysuitedmust'] = 'Regra {$a->index} ({$a->label}): precisa ir para {$a->groups}, e nenhum grupo permitido pelas regras tinha lugar.';
$string['auditwhysuitedpartly'] = 'Regra {$a->index} ({$a->label}): vai para {$a->groups}. Este grupo tinha {$a->left} para {$a->needed} participantes desta execução.';
$string['auditwhytogether'] = 'Regra {$a->index} · Manter juntos · {$a->label}: valor "{$a->value}" — alocado(a) com mais {$a->count} do mesmo valor.';
$string['auditwhyunsuited'] = 'Regra {$a->index} ({$a->label}): deveria ir para {$a->groups}, e está aqui por falta de lugar ou por causa de uma regra acima.';
$string['auditwritten'] = 'Gravadas';
$string['backadjust'] = 'Voltar e ajustar';
$string['backadjustshort'] = 'Voltar';
$string['backtogroups'] = 'Voltar aos grupos';
$string['balanceaverage'] = 'Média';
$string['balancecounted'] = 'Com nota';
$string['balanceideal'] = 'ideal {$a}';
$string['balancemoregroups'] = '… e mais {$a} grupos';
$string['balancenovalue'] = 'Sem valor';
$string['balanceoffcell'] = '(a 2 ou mais do ideal)';
$string['balanceother'] = 'Outros';
$string['balanceoverall'] = 'Total';
$string['balancerange'] = 'Menor–maior';
$string['balanceverdictaverages'] = 'Médias dos grupos a até {$a} da média geral';
$string['balanceverdictoff'] = 'Grupos a 2 ou mais do ideal: {$a}';
$string['balanceverdictwithin'] = 'Todos os grupos a até {$a} do ideal';
$string['barlabel'] = 'Filtros dos grupos';
$string['barthing'] = 'grupo';
$string['barthings'] = 'grupos';
$string['bulkeditfootnote'] = 'A descrição, a imagem e as demais configurações abrem em "Editar".';
$string['bulkeditgroups'] = 'Editar grupos em lote';
$string['cellname'] = '{$a->column}, {$a->group}';
$string['chosenoptions'] = 'Opções escolhidas';
$string['cleanupfieldsonuninstall'] = 'Remover campos de grupo ao desinstalar';
$string['cleanupfieldsonuninstall_desc'] = 'Se habilitado, desinstalar o plugin exclui os campos personalizados de grupo provisionados por ele (vagas, local, o endereço onde o site tem esse tipo de campo e as características de grupo) junto com os valores armazenados em cada grupo. Se desabilitado, os campos e seus dados são mantidos e podem ser gerenciados nos campos personalizados de grupo.';
$string['clearselection'] = 'Limpar seleção';
$string['cohortsourcelabel'] = 'Coorte: {$a}';
$string['columncreated'] = 'Criado em';
$string['columndescription'] = 'Descrição';
$string['columnenrolmentkey'] = 'Código de inscrição';
$string['columnfreeseats'] = 'Vagas livres';
$string['columngroup'] = 'Grupo';
$string['columngroupings'] = 'Agrupamentos';
$string['columnheadingfields'] = 'Campos personalizados';
$string['columnheadinggroup'] = 'Grupo';
$string['columnidnumber'] = 'Número de identificação';
$string['columnmembers'] = 'Membros';
$string['columnmessaging'] = 'Mensagens do grupo';
$string['columnmodified'] = 'Última modificação';
$string['columnname'] = 'Nome do grupo';
$string['columnnamehint'] = 'Editado na primeira coluna';
$string['columnparticipation'] = 'Participação';
$string['columnpicture'] = 'Imagem';
$string['columnreadonly'] = 'Somente leitura';
$string['columnsetaccess'] = 'Acesso';
$string['columnsetdistribution'] = 'Distribuição';
$string['columnsetidentity'] = 'Identificação';
$string['columnvisibility'] = 'Visibilidade';
$string['coverageapproximate'] = 'As distâncias serão aproximadas: você pode medir a partir deste campo, mas não ler o que há nele, então cada casa conta como o centro de uma área de cerca de 1 km.';
$string['coveragecity'] = '{$a} endereços informam só a cidade, o que não basta para medir.';
$string['coveragecityone'] = '1 endereço informa só a cidade, o que não basta para medir.';
$string['coverageexpired'] = '{$a} localizações venceram.';
$string['coverageexpiredone'] = '1 localização venceu.';
$string['coveragefailed'] = 'Não foi possível contar os endereços agora. A pré-visualização diz quantos participantes foram medidos.';
$string['coveragenogroups'] = 'Os grupos precisam de um endereço: nenhum dos selecionados tem um endereço localizado, então esta regra não tem até onde medir.';
$string['coveragenone'] = '{$a} participantes não têm um endereço que possa ser localizado.';
$string['coveragenoneone'] = '1 participante não tem um endereço que possa ser localizado.';
$string['coveragesummary'] = '{$a->located} de {$a->people} participantes localizados, {$a->groupslocated} de {$a->groups} grupos.';
$string['coveragewait'] = 'Conferindo os endereços…';
$string['distributeparticipants'] = 'Distribuir participantes';
$string['docklabel'] = 'Agir sobre os grupos selecionados';
$string['editgroupsettings'] = 'Configurações do grupo — {$a}';
$string['editunsavedquestion'] = '"{$a}" tem alterações não salvas. Salve-as antes de abrir as configurações, para que o formulário mostre o que está na tabela.';
$string['editunsavedsave'] = 'Salvar e abrir';
$string['editunsavedtitle'] = 'Alterações não salvas neste grupo';
$string['enrolmentkeyreload'] = 'Mostrada quando a coluna é exibida';
$string['enrolstartbadge'] = 'início {$a}';
$string['erroralreadyapplied'] = 'Esta distribuição já foi aplicada. Para distribuir participantes de novo, inicie uma nova distribuição a partir da página de grupos.';
$string['errorhiddenvisibility'] = 'Indisponível com esta visibilidade: o Moodle desativa a opção quando os membros do grupo não podem ver quem mais está nele.';
$string['erroridnumberpending'] = 'Este número de identificação ainda pertence a um grupo cujo número de identificação muda no mesmo salvamento. Salve aquele grupo primeiro ou dê a um deles um número de identificação provisório.';
$string['errorinvalidchoice'] = 'Escolha uma das opções oferecidas.';
$string['errorlockedmembers'] = 'Bloqueado: o grupo tem membros.';
$string['errornamepending'] = 'O nome "{$a}" ainda pertence a um grupo renomeado no mesmo salvamento. Salve aquele grupo primeiro ou dê a um deles um nome provisório.';
$string['errornearestarrival'] = 'Regra {$a->index}: o lugar em "{$a->box}" não foi localizado. Digite o CEP de uma rua ou coordenadas, como -23.561, -46.656, ou deixe a caixa vazia.';
$string['errornearestfar'] = 'Regra {$a->index}: a distância a partir da qual as pessoas são medidas de onde chegam precisa ser um número inteiro de quilômetros, de 0 a {$a->limit}.';
$string['errornearesttolerance'] = 'Regra {$a->index}: a distância em que os grupos contam como igualmente próximos precisa ser um número inteiro de quilômetros, de 0 a {$a->limit}.';
$string['errornearesttwice'] = 'Regra {$a}: outra regra já decide pela distância, e uma distribuição aceita só uma. Remova uma delas.';
$string['errornogroups'] = 'Selecione ao menos um grupo existente para distribuir os participantes.';
$string['errornogroupsedit'] = 'Selecione ao menos um grupo existente para editar.';
$string['erroroverbookrange'] = 'O overbooking deve estar entre 0 e 99.';
$string['errorpartlyapplied'] = 'Parte desta distribuição já foi aplicada, por isso ela não pode ser aplicada de novo. Para distribuir os participantes restantes, inicie uma nova distribuição a partir da página de grupos.';
$string['errorruleselfreference'] = 'A regra {$a->index} usa "{$a->group}", que é um dos grupos em que esta distribuição escreve. Seus membros já estão nele e mais ninguém tem esse valor, portanto a regra não teria efeito. Escolha outro grupo.';
$string['errorseatswhole'] = 'Você deve informar um número inteiro aqui.';
$string['errorstale'] = 'Inscrições ou grupos mudaram, ou o plugin foi atualizado, desde a pré-visualização; nada foi aplicado. Execute a distribuição novamente.';
$string['errorsuitedincomplete'] = 'A regra {$a} está incompleta: escolha a resposta e o que os grupos precisam ter.';
$string['errortaskpending'] = 'Já existe uma distribuição sendo aplicada neste curso. Aguarde a conclusão antes de iniciar outra.';
$string['event_distribution_applied'] = 'Distribuição aplicada';
$string['event_locations_requested'] = 'Localizações vencidas solicitadas';
$string['facetcapacity'] = 'Capacidade';
$string['facetchanges'] = 'Alterações';
$string['facetempty'] = 'Vazio';
$string['facetfree'] = 'Com vagas livres';
$string['facetfull'] = 'Lotado';
$string['facetnogrouping'] = 'Sem agrupamento';
$string['facetnomatch'] = 'Nada corresponde à busca.';
$string['facetnotset'] = 'Não definido';
$string['facetover'] = 'Acima da capacidade';
$string['facetrefused'] = 'Não salvas';
$string['facetsearchgroupings'] = 'Pesquisar {$a} agrupamentos';
$string['facetset'] = 'Definido';
$string['facetunsaved'] = 'Não salvas';
$string['facetwithmembers'] = 'Com membros';
$string['facetwithoutpicture'] = 'Sem imagem';
$string['facetwithpicture'] = 'Com imagem';
$string['featurecomputers'] = 'Computadores na sala';
$string['featuredropoff'] = 'Área de desembarque';
$string['featurefields'] = 'Características de grupo a criar';
$string['featurefields_desc'] = 'Campos dos grupos que a regra **Grupo adequado** pode pedir. Cada campo marcado é criado ao salvar esta página, em *Campos personalizados de grupo*; um que já existe fica como está. Desmarcar um campo não o exclui: isso é feito na página dos campos personalizados de grupo. Qualquer outro campo dos grupos do tipo caixa de seleção ou número também pode ser usado na regra.';
$string['featurelatestart'] = 'Começa mais tarde';
$string['featureparking'] = 'Vagas de estacionamento';
$string['featurespecialservice'] = 'Lugares com atendimento especial';
$string['featurestation'] = 'Estação por perto';
$string['featurestepfree'] = 'Acesso sem degraus';
$string['featuretwowheelers'] = 'Lugares para motos e bicicletas';
$string['featurevisitors'] = 'Para visitantes';
$string['fieldaddress'] = 'Endereço';
$string['fieldcategory'] = 'Distribuição';
$string['fieldlocation'] = 'Local';
$string['fieldseats'] = 'Vagas';
$string['gradecountedof'] = '{$a->counted} de {$a->total}';
$string['graderange'] = '{$a->low}–{$a->high}';
$string['gradesourcelabel'] = 'Nota: {$a}';
$string['groupdist:distribute'] = 'Distribuir participantes nos grupos do curso';
$string['groupdist:viewauditlog'] = 'Ver o log de auditoria de distribuições';
$string['groupnewmembers'] = '{$a} novos membros';
$string['groupsourcelabel'] = 'Grupo: {$a}';
$string['idnumbercolumn'] = 'Número de identificação';
$string['ignoregrouped'] = 'Ignorar usuários já nos grupos selecionados';
$string['ignoregrouped_help'] = 'Se os participantes que já pertencem a algum dos grupos selecionados entram na distribuição. Nos dois casos eles ficam onde estão: ninguém é movido nem adicionado a um segundo grupo.

* Marcado: eles ficam de fora, e as regras não os contam.
* Desmarcado: as regras os contam como membros de seus grupos. **Manter separados** afasta os demais de um valor que eles têm, **Manter juntos** leva para o grupo deles quem tem o mesmo valor, e **Equilibrar entre os grupos** os conta no equilíbrio.

Quando usar cada uma:

* Distribuir quem se inscreveu depois de os grupos estarem formados, sejam quais forem os valores: marcado.
* Completar grupos que precisam continuar equilibrados, ou que só podem ter um mentor cada: desmarcado.

**Exemplo**: um grupo já tem um mentor e uma regra mantém os mentores separados. Marcado, um segundo mentor pode cair nele; desmarcado, o segundo mentor vai para outro grupo.';
$string['includefutureenrol'] = 'Incluir inscrições com início futuro';
$string['includefutureenrol_help'] = 'Se os participantes cuja inscrição começa em uma data futura entram na distribuição.

* Marcado: eles são distribuídos agora, junto com quem já começou.
* Desmarcado: só é distribuído quem já teve a inscrição iniciada.

Quando usar cada uma:

* Formar os grupos antes de o curso começar: marcado.
* Um curso com várias turmas de entrada, em que cada uma recebe seus grupos quando começa: desmarcado.

**Exemplo**: hoje é 10 de março e algumas inscrições começam em 1º de abril. Marcado, esses participantes recebem um grupo hoje; desmarcado, ficam para uma distribuição posterior.

Só tem efeito com "Incluir apenas inscrições ativas" marcado: sem esse filtro, todos os inscritos participam, sejam quais forem as datas.';
$string['kit_allgroupings'] = 'Todos os agrupamentos';
$string['kit_alwaysshown'] = 'Sempre exibida';
$string['kit_any'] = 'Qualquer';
$string['kit_cards'] = 'Cartões';
$string['kit_clearall'] = 'Limpar tudo';
$string['kit_clearfilters'] = 'Limpar filtros';
$string['kit_cleartext'] = 'Limpar texto';
$string['kit_columns'] = 'Colunas';
$string['kit_columnsets'] = 'Conjuntos';
$string['kit_count'] = '{$a->count} {$a->things}';
$string['kit_defaultcolumns'] = 'Colunas padrão';
$string['kit_download'] = 'Baixar';
$string['kit_facetchip'] = '{$a->facet}: {$a->value}';
$string['kit_favourites'] = 'Favoritos';
$string['kit_favouritescount'] = 'Favoritos ({$a})';
$string['kit_filters'] = 'Filtros';
$string['kit_filtersinforce'] = 'Filtros em vigor: {$a}';
$string['kit_groupby'] = 'Agrupar por';
$string['kit_grouping'] = 'Agrupamento';
$string['kit_list'] = 'Lista';
$string['kit_more'] = 'Mais {$a}: refine a busca.';
$string['kit_moregrouping'] = 'Mais {$a}: refine a busca ou escolha um agrupamento.';
$string['kit_new'] = 'Nova';
$string['kit_nomatch'] = 'Nenhuma opção corresponde.';
$string['kit_organise'] = 'Organizar';
$string['kit_removefilter'] = 'Remover filtro {$a}';
$string['kit_resetwidths'] = 'Restaurar a largura das colunas';
$string['kit_searchchip'] = 'Busca: {$a}';
$string['kit_searchoptions'] = 'Buscar em {$a} opções';
$string['kit_show'] = 'Mostrar resultados';
$string['kit_showcount'] = 'Mostrar {$a}';
$string['kit_sortby'] = 'Ordenar por';
$string['kit_startfilter'] = 'Comece por um filtro';
$string['kit_table'] = 'Tabela';
$string['kit_view'] = 'Visualização';
$string['kit_viewauto'] = 'Automática';
$string['kit_viewautohint'] = 'Cartões em tela estreita';
$string['legenddirty'] = 'alteração não salva';
$string['legendlocked'] = 'bloqueado: o grupo tem membros (pressione o cadeado para saber por quê)';
$string['legendnoseats'] = '"{$a}" não definido';
$string['legendover'] = 'membros acima de "{$a}"';
$string['loadingfailed'] = 'Não foi possível carregar os grupos.';
$string['loadingretry'] = 'Tentar novamente';
$string['loadingrows'] = 'Carregando grupos...';
$string['loadmoregroups'] = 'Mostrar mais grupos';
$string['locatenone'] = 'Não há localização vencida a pedir agora.';
$string['locatenow'] = 'Localizar agora';
$string['locatequeued'] = '{$a} localizações serão pedidas de novo em segundo plano. Os números mudam quando elas chegarem: abra esta página de novo em alguns minutos.';
$string['locatequeuedone'] = '1 localização será pedida de novo em segundo plano. Os números mudam quando ela chegar: abra esta página de novo em alguns minutos.';
$string['lockbuttonparticipation'] = 'Por que a participação está bloqueada em {$a}';
$string['lockbuttonvisibility'] = 'Por que a visibilidade está bloqueada em {$a}';
$string['lockcurrent'] = 'Atual';
$string['lockhowheading'] = 'Para alterar';
$string['lockhowto'] = 'Esvazie o grupo na página de membros, altere a configuração e adicione os membros de volta. Ou crie um grupo com a configuração desejada e mova os membros para ele.';
$string['locklead'] = 'Bloqueado em {$a->group}: o grupo tem {$a->members} membros.';
$string['lockmemberslink'] = 'Abrir a página de membros';
$string['lockmodeall'] = 'Todos os participantes do curso veem quem está no grupo.';
$string['lockmodemembers'] = 'Quem não está no grupo não vê o grupo nem seus membros.';
$string['lockmodenone'] = 'Somente professores veem o grupo e seus membros.';
$string['lockmodeown'] = 'Os membros veem que estão no grupo, mas não quem mais está.';
$string['lockparticipationwhat'] = 'Com a participação ativada, o grupo aparece no menu de grupos das atividades no modo de grupos separados ou visíveis.';
$string['locktitleparticipation'] = 'Por que a participação está bloqueada';
$string['locktitlevisibility'] = 'Por que a visibilidade está bloqueada';
$string['locktooltip'] = 'Por que está bloqueado?';
$string['lockwhyheading'] = 'Por que não pode ser alterada agora';
$string['lockwhyparticipation'] = 'Ela fica bloqueada junto com a visibilidade: quando o grupo tem membros, o Moodle mantém as duas como estavam quando os membros entraram.';
$string['lockwhyvisibility'] = 'Os membros entraram com esta configuração, e é ela que decide quem pode vê-los. Uma alteração exporia ou esconderia essa participação, por isso o Moodle só a permite com o grupo vazio.';
$string['maxaffinityrules'] = 'Máximo de regras de afinidade';
$string['maxaffinityrules_desc'] = 'Limite superior de regras de afinidade aceitas por distribuição. Um guarda-corpo de validação — o custo da alocação cresce de forma aproximadamente linear com o número de regras.';
$string['memberscolumn'] = 'Membros';
$string['memberscolumnunit'] = 'membros';
$string['membersnotshown'] = '+ {$a} participantes não exibidos na amostra';
$string['messageprovider:applyresult'] = 'Resultado de uma distribuição de participantes em segundo plano';
$string['modeapart'] = 'Manter separados';
$string['modebalance'] = 'Equilibrar entre os grupos';
$string['modenearest'] = 'Grupo mais próximo';
$string['modesuited'] = 'Grupo adequado';
$string['modesuitednofeature'] = 'Grupo adequado (os grupos não têm campo de caixa de seleção ou número)';
$string['modetogether'] = 'Manter juntos';
$string['nearestabout'] = 'cerca de {$a} km';
$string['nearestfarboth'] = 'quem mora a mais de {$a->far} km é medido a partir de "{$a->city}" (outra cidade) ou "{$a->state}" (outro estado)';
$string['nearestfarcity'] = 'quem mora a mais de {$a->far} km é medido a partir de "{$a->city}" (outra cidade)';
$string['nearestfarnone'] = 'quem mora a mais de {$a->far} km é alocado pelas outras regras';
$string['nearestfarstate'] = 'quem mora a mais de {$a->far} km é medido a partir de "{$a->state}" (outro estado)';
$string['nearestfew'] = 'menos de {$a} participantes';
$string['nearestfromcity'] = 'de onde chega quem vem de outra cidade';
$string['nearestfromhome'] = 'do endereço';
$string['nearestfromstate'] = 'de onde chega quem vem de outro estado';
$string['nearestgroupkm'] = '{$a->group} ({$a->distance})';
$string['nearestgroupmore'] = '{$a->group} e mais {$a->count}';
$string['nearestinnearest'] = 'No grupo mais próximo';
$string['nearestkm'] = '{$a} km';
$string['nearestlongest'] = 'Maior';
$string['nearestmeasured'] = 'Medidos';
$string['nearestneeds'] = 'Para distribuir participantes pela distância, instale os plugins de endereço: local_address, profilefield_address e customfield_address.';
$string['nearestnoaddress'] = 'sem endereço localizado';
$string['nearestrule'] = '{$a->field} → grupo mais próximo, em faixas de {$a->tolerance} km';
$string['nearestruleexact'] = '{$a} → grupo mais próximo';
$string['nearestunderone'] = 'menos de 1 km';
$string['nearestverdict'] = '{$a->average} em média, {$a->longest} no trajeto mais longo; {$a->nearest} de {$a->measured} no grupo mais próximo.';
$string['nearestverdictfew'] = '{$a->nearest} de {$a->measured} no grupo mais próximo. As distâncias são informadas a partir de {$a->min} participantes.';
$string['nearestverdictnobody'] = 'Nenhum participante foi medido.';
$string['nearestverdictpart'] = '{$a->average} em média, {$a->longest} no trajeto mais longo, sem os grupos com menos de {$a->min}; {$a->nearest} de {$a->measured} no grupo mais próximo.';
$string['nearestwhyequal'] = 'Mais perto, mas igualmente próximo para a regra: {$a}.';
$string['nearestwhyfull'] = 'Mais perto, mas sem vaga: {$a}.';
$string['nearestwhyopen'] = 'Mais perto, com vaga: {$a}. Outra regra pode ter mantido este participante aqui.';
$string['nomatch'] = 'Nenhum grupo corresponde à busca e aos filtros.';
$string['noopallplaced'] = 'Todos os participantes que correspondem aos filtros já pertencem a um dos grupos selecionados, portanto não há nada a adicionar.';
$string['noopheading'] = 'Esta execução não adicionaria ninguém';
$string['noophintignoregrouped'] = 'O filtro "Ignorar usuários já nos grupos selecionados" está ativo, então quem já foi alocado por uma execução anterior fica de fora.';
$string['noopnocandidates'] = 'Nenhum participante do curso corresponde aos filtros exibidos acima, portanto não há ninguém para distribuir.';
$string['noopnogroups'] = 'Nenhum dos grupos selecionados existe mais — eles foram excluídos enquanto esta pré-visualização estava aberta. Volte e escolha os grupos novamente.';
$string['noopnoroom'] = 'Há participantes que correspondem aos filtros, mas nenhum grupo pode recebê-los: ou todos os grupos estão lotados, ou os únicos com vaga são grupos a que eles já pertencem. Ajuste as vagas, o overbooking ou os grupos selecionados.';
$string['nopicture'] = 'Sem imagem';
$string['noseatsnote'] = '{$a->noseats} dos {$a->total} grupos selecionados não têm valor em "{$a->field}" — serão tratados como sem limite.';
$string['notavailable'] = 'Indisponível';
$string['nothingtoapply'] = 'A distribuição não adicionaria nenhum membro; nada foi aplicado.';
$string['overbook'] = 'Overbooking por grupo';
$string['overbook_help'] = 'Quantos participantes cada grupo pode receber além das vagas declaradas.

* 0: nenhum grupo passa das suas vagas.
* Um número maior: todo grupo com vagas declaradas pode passar delas em até esse número.

Quando usar cada uma:

* Salas ou laboratórios com número fixo de lugares: 0.
* Grupos que costumam perder alguns participantes nas primeiras semanas: um número pequeno.

**Exemplo**: com 30 vagas e overbooking de 2, um grupo chega a no máximo 32 participantes, contando os que já tem.

Só tem efeito enquanto as vagas são respeitadas, e grupos sem número de vagas não têm limite em nenhum dos casos.';
$string['pagernext'] = 'Próxima página';
$string['pagerprevious'] = 'Página anterior';
$string['pagerrange'] = '{$a->from}-{$a->to} de {$a->total}';
$string['pagesize'] = 'Grupos por página';
$string['passwordreload'] = 'Mostrado quando a coluna é exibida';
$string['pluginname'] = 'Distribuição de grupos';
$string['previewcapped'] = 'Pré-visualização limitada a {$a->cap} de {$a->total} grupos. A aplicação da distribuição cobre todos os grupos normalmente.';
$string['previewdistribution'] = 'Pré-visualizar distribuição';
$string['previewnothingsaved'] = 'Pré-visualização da distribuição em {$a} grupos selecionados. Nada foi gravado ainda — as participações só são escritas ao aplicar.';
$string['previewstale'] = 'Inscrições ou grupos mudaram, ou o plugin foi atualizado, durante a pré-visualização. Recarregue a pré-visualização antes de aplicar.';
$string['privacy:metadata:core_group'] = 'Uma distribuição adiciona os participantes aos grupos do curso selecionados; o plugin exporta e apaga as participações que adicionou.';
$string['privacy:metadata:core_message'] = 'Um grupo do curso pode ter uma conversa; para cada participação que adicionou, o plugin exporta as mensagens da conversa do grupo e apaga os dados do usuário nela junto com a participação.';
$string['privacy:metadata:local_groupdist_run'] = 'Uma fotografia por execução de distribuição aplicada: quem executou e os insumos de que o plano foi função.';
$string['privacy:metadata:local_groupdist_run:courseid'] = 'O curso em que a distribuição rodou.';
$string['privacy:metadata:local_groupdist_run:optionsjson'] = 'As opções da distribuição como escolhidas no momento da aplicação, entre elas as regras de afinidade com a resposta que uma regra de grupo adequado procura.';
$string['privacy:metadata:local_groupdist_run:rulesjson'] = 'As regras de afinidade, com os rótulos das fontes resolvidos no momento da aplicação e, numa regra de grupo adequado, a resposta que ela procura e o campo de grupo que ela pede. Se participantes da execução tinham essa resposta, ela é apagada, aqui e nas opções, junto com o último deles.';
$string['privacy:metadata:local_groupdist_run:status'] = 'O desfecho da execução (concluída, parcial ou abortada).';
$string['privacy:metadata:local_groupdist_run:timecreated'] = 'Quando a execução foi aplicada.';
$string['privacy:metadata:local_groupdist_run:userid'] = 'O usuário que aplicou a distribuição (0 após pseudonimização).';
$string['privacy:metadata:local_groupdist_run:warningsjson'] = 'Os avisos da execução. Um aviso pode citar um valor de regra que pelo menos dois participantes compartilhavam (um valor que uma regra de manter separados não conseguiu espalhar, ou um valor de manter juntos que foi dividido); ele é mantido quando um deles é excluído.';
$string['privacy:metadata:local_groupdist_run_user'] = 'Fotografia por participante de uma execução: os valores das regras no momento da aplicação, o grupo planejado e o desfecho da escrita.';
$string['privacy:metadata:local_groupdist_run_user:groupid'] = 'O grupo em que o participante foi planejado.';
$string['privacy:metadata:local_groupdist_run_user:userid'] = 'O participante (0 após pseudonimização).';
$string['privacy:metadata:local_groupdist_run_user:valuesjson'] = 'O valor do participante em cada regra no momento da aplicação (valores de campos de perfil, pertencimento a coortes e a grupos e a nota final de uma regra por item de nota). Em uma regra de grupo mais próximo, no lugar do endereço: a quantos quilômetros inteiros o participante estava do seu grupo e do mais próximo, se isso foi medido a partir do endereço ou de onde chega quem vem de outra cidade ou estado, e quais grupos ficavam mais perto; ou que nenhuma distância foi medida, porque o endereço não tinha localização conhecida, ou ficava longe de todos os grupos e a regra não tinha um ponto de chegada localizado para ele. Apagado na pseudonimização.';
$string['privacy:metadata:local_groupdist_run_user:writestatus'] = 'Se a participação foi gravada, falhou, era desnecessária ou não encontrou vaga.';
$string['privacy:metadata:preference:bulkeditcols'] = 'As colunas que o usuário escolheu mostrar na tabela de edição de grupos em lote e os campos personalizados de grupo já vistos ali.';
$string['privacy:metadata:preference:bulkeditwidths'] = 'As larguras, em pixels, que o usuário deu às colunas da tabela de edição de grupos em lote.';
$string['recapcohort'] = 'Coorte: {$a}';
$string['recapoverbook'] = 'Overbooking: até +{$a} por grupo';
$string['recaprole'] = 'Papel: {$a}';
$string['recaprule'] = '{$a->index} · {$a->mode}: {$a->label}';
$string['reshuffle'] = 'Sortear de novo';
$string['reshuffleshort'] = 'Sortear';
$string['resizecolumn'] = 'Redimensionar a coluna {$a}';
$string['revealhide'] = 'Ocultar {$a}';
$string['revealkeyhide'] = 'Ocultar código de inscrição';
$string['revealkeyname'] = 'Mostrar código de inscrição de {$a}';
$string['revealkeyshow'] = 'Mostrar código de inscrição';
$string['revealname'] = 'Mostrar {$a->column} de {$a->group}';
$string['revealshow'] = 'Mostrar {$a}';
$string['rowtitle'] = '{$a->name} (#{$a->id})';
$string['ruleaddressonlynearest'] = 'Um endereço só serve para medir a distância.';
$string['ruleaddresstaken'] = '{$a} — outra regra já decide pela distância (indisponível)';
$string['ruleanswer'] = 'Resposta';
$string['ruleanswerlabel'] = 'Resposta da regra {$a}';
$string['rulearrivalcity'] = 'De outra cidade';
$string['rulearrivalcityhint'] = 'Onde chegam, como a rodoviária: um CEP, um endereço ou coordenadas.';
$string['rulearrivalstate'] = 'De outro estado';
$string['rulearrivalstatehint'] = 'Onde chegam, como o aeroporto: um CEP, um endereço ou coordenadas.';
$string['rulechooseanswer'] = 'Escolha a resposta…';
$string['rulechoosecohort'] = 'Escolha a coorte…';
$string['rulechoosefeature'] = 'Escolha o campo do grupo…';
$string['rulechoosefield'] = 'Escolha o campo…';
$string['rulechoosegrade'] = 'Escolha o item de nota…';
$string['rulechoosegroup'] = 'Escolha o grupo…';
$string['ruleclearsource'] = 'Limpar a origem escolhida para a regra {$a}';
$string['rulecohortlabel'] = 'Coorte da regra {$a}';
$string['rulecohortsearchlabel'] = 'Pesquisa de coorte da regra {$a}';
$string['ruleconnector'] = 'e também';
$string['ruledelete'] = 'Remover regra {$a}';
$string['rulefarlabel'] = 'Regra {$a}: distância a partir da qual as pessoas contam como vindas de longe';
$string['rulefarnever'] = '— (nunca)';
$string['rulefeaturelabel'] = 'Campo de grupo da regra {$a}';
$string['rulefieldlabel'] = 'Campo da regra {$a}';
$string['rulegradelabel'] = 'Item de nota da regra {$a}';
$string['rulegradeonlybalance'] = 'Um item de nota só pode ser equilibrado entre os grupos.';
$string['rulegroupdestinationblocked'] = '{$a} — é destino desta distribuição (indisponível)';
$string['rulegrouplabel'] = 'Grupo da regra {$a}';
$string['rulegroupsearchlabel'] = 'Busca de grupo da regra {$a}';
$string['ruleis'] = 'é';
$string['ruleisnot'] = 'não é';
$string['rulemember'] = 'faz parte';
$string['rulemodelabel'] = 'Estratégia da regra {$a}';
$string['rulemovedown'] = 'Descer prioridade da regra {$a}';
$string['rulemoveup'] = 'Subir prioridade da regra {$a}';
$string['rulemust'] = 'Obrigatório';
$string['rulemustlabel'] = 'Força da regra {$a}';
$string['rulenearestaway'] = 'são medidas a partir de onde chegam';
$string['rulenearestequal'] = 'uns dos outros contam como igualmente próximos';
$string['rulenearestfar'] = 'Pessoas que moram a mais de';
$string['rulenearestwithin'] = 'Grupos a até';
$string['rulenegatelabel'] = 'Condição da regra {$a}';
$string['rulenonmember'] = 'não faz parte';
$string['ruleprefer'] = 'Preferência';
$string['rulereportheading'] = 'Relatório por regra';
$string['rulereportkept'] = 'Inclui {$a} participantes que já estão nestes grupos.';
$string['rulereportkeptone'] = 'Inclui 1 participante que já está nestes grupos.';
$string['rulereportmore'] = '… e mais {$a} valores';
$string['rulereportnograde'] = '{$a} participantes sem nota';
$string['rulereportnogradeone'] = '1 participante sem nota';
$string['rulereportnotmeasured'] = '{$a} participantes não medidos';
$string['rulereportnotmeasuredone'] = '1 participante não medido';
$string['rulereportnovalue'] = '{$a} participantes sem valor';
$string['rulereportnovalueone'] = '1 participante sem valor';
$string['rulereportsplit'] = 'dividido entre {$a} grupos';
$string['rulereportviolations'] = '{$a} repetições dentro de grupo';
$string['rulesearchcount'] = '{$a} resultados';
$string['rulesearchcountone'] = '1 resultado';
$string['rulesearchnogroups'] = 'Nenhum grupo encontrado';
$string['rulesearchnoresults'] = 'Nenhuma coorte encontrada';
$string['rulesearchresults'] = 'Resultados da busca da regra {$a}';
$string['rulesprioritynote'] = 'Todas as regras se aplicam ao mesmo tempo (E). A ordem define a prioridade: quando regras entram em conflito, ou quando um agrupamento precisa ser dividido por falta de vagas, a regra mais acima prevalece e a violação é contada na regra mais abaixo — sempre com aviso na pré-visualização.';
$string['rulestatusaverage'] = 'média {$a->average} · geral {$a->overall}';
$string['rulestatusbalance'] = '{$a->value} {$a->count} · ideal {$a->ideal}';
$string['rulestatusnearest'] = '{$a} em média';
$string['rulestatusrepeats'] = '{$a} repetições';
$string['rulestatussuited'] = '{$a} atendidos';
$string['rulestatusunsuited'] = '{$a} não atendidos';
$string['rulestatusvalues'] = '{$a} valores';
$string['rulesuitedanswer'] = 'Quem tem como resposta';
$string['rulesuitedgroups'] = 'vai para grupos';
$string['rulesuitedmember'] = 'Quem';
$string['rulesuitedunanswered'] = 'Sem resposta:';
$string['ruletolerancelabel'] = 'Regra {$a}: distância em que os grupos são igualmente próximos';
$string['ruletypecohort'] = 'Coorte';
$string['ruletypefield'] = 'Campo de perfil';
$string['ruletypegrade'] = 'Item de nota';
$string['ruletypegroup'] = 'Grupo';
$string['ruletypelabel'] = 'Tipo da regra {$a}';
$string['ruleunansweredlabel'] = 'Regra {$a}: quem não tem resposta';
$string['ruleunansweredno'] = 'a regra não se aplica';
$string['ruleunansweredyes'] = 'a regra também se aplica';
$string['rulewith'] = 'com';
$string['rulewithlabel'] = 'Regra {$a}: grupos com ou sem o campo';
$string['rulewithout'] = 'sem';
$string['samplesheading'] = 'Amostra da distribuição — até 5 participantes por grupo';
$string['savedchanges'] = '{$a} alterações salvas.';
$string['savedconversations'] = 'Mensagens do grupo ativadas, numa nova conversa com todos os membros, em: {$a}';
$string['savefailedcells'] = '{$a} alteração(ões) não puderam ser salvas. As células estão marcadas na tabela: corrija-as e salve novamente.';
$string['savingprogress'] = 'Salvando… ({$a->done}/{$a->total})';
$string['scopeall'] = 'Todos os grupos';
$string['scopelabel'] = 'Grupos listados';
$string['scopeselected'] = 'Selecionados';
$string['searchlabel'] = 'Buscar grupos pelo nome';
$string['seatsignored'] = 'Vagas não consideradas';
$string['seatssection'] = 'Vagas e overbooking';
$string['selectedgroups'] = 'Grupos selecionados ({$a})';
$string['selectedgroupsnote'] = 'A seleção vem da página de grupos. Para mudá-la, volte e selecione outros grupos.';
$string['selectedonpage'] = '{$a} selecionado(s) nesta página';
$string['selectgroup'] = 'Selecionar {$a}';
$string['selectpage'] = 'Selecionar todos desta página';
$string['setmessagingconfirm'] = 'Ativar as mensagens para {$a} grupos? Cada um cria uma conversa com todos os membros.';
$string['setmessagingconfirmbutton'] = 'Ativar para {$a}';
$string['setmessagingconfirmtitle'] = 'Ativar as mensagens do grupo';
$string['setvalue'] = 'Definir um valor…';
$string['setvaluecommit'] = 'Definir para {$a}';
$string['setvaluefield'] = 'Campo';
$string['setvaluehint'] = 'O valor entra na tabela como alterações não salvas: nada é gravado até você clicar em "Salvar mudanças".';
$string['setvaluemore'] = 'e mais {$a}';
$string['setvalueskiplockedparticipation'] = '{$a} grupo(s) ignorado(s): a participação fica bloqueada quando o grupo tem membros.';
$string['setvalueskiplockedvisibility'] = '{$a} grupo(s) ignorado(s): a visibilidade fica bloqueada quando o grupo tem membros.';
$string['setvalueskipother'] = '{$a} grupo(s) ignorado(s): este campo não pode ser editado na linha deles.';
$string['setvalueskipunavailable'] = '{$a} grupo(s) ignorado(s): a visibilidade deles oculta os membros, então esta configuração fica desativada.';
$string['setvaluetitle'] = 'Definir um valor para {$a} grupos';
$string['setvaluetitleone'] = 'Definir um valor para 1 grupo';
$string['setvalueunique'] = '{$a} deve ser único no curso: o salvamento recusa o mesmo valor em todos os grupos menos um.';
$string['setvaluevalue'] = 'Valor';
$string['showinggroups'] = 'Exibindo {$a->shown} de {$a->total} grupos';
$string['stataverage'] = 'média de novos membros por grupo';
$string['statcandidates'] = 'participantes a distribuir';
$string['statgroups'] = 'grupos selecionados';
$string['statseats'] = 'vagas declaradas + overbooking usado';
$string['statushidden'] = '{$a} em colunas ocultas';
$string['statusnew'] = 'Novo';
$string['statusnone'] = 'Sem alterações não salvas';
$string['statusshow'] = 'Mostrar';
$string['statusshowunsaved'] = 'Mostrar não salvas';
$string['statusunsaved'] = '{$a->changes} alteração(ões) não salva(s) em {$a->groups} grupo(s)';
$string['statwarnings'] = 'avisos';
$string['suitedgroup'] = 'Deveriam vir para cá';
$string['suitedis'] = '{$a->field}: "{$a->answer}"';
$string['suitediserased'] = '{$a}: (resposta removida do registro)';
$string['suitedisnot'] = '{$a->field}: diferente de "{$a->answer}"';
$string['suitedisnoterased'] = '{$a}: diferente de (resposta removida do registro)';
$string['suitedmembers'] = 'Membros de "{$a}"';
$string['suitednonmembers'] = 'Fora de "{$a}"';
$string['suitednotserved'] = 'Não atendidos';
$string['suitedoffer'] = '{$a->left} de {$a->total} livres';
$string['suitedrule'] = '{$a->who} → {$a->groups}';
$string['suitedrulemust'] = '{$a->who} → {$a->groups} (obrigatório)';
$string['suitedverdict'] = '{$a->served} de {$a->total} participantes que deveriam ir para {$a->groups} estão lá.';
$string['suitedverdictnobody'] = 'Nenhum participante desta execução deveria ir para {$a->groups}.';
$string['suitedwith'] = 'grupos com {$a}';
$string['suitedwithout'] = 'grupos sem {$a}';
$string['task_apply_distribution'] = 'Aplicar distribuição de participantes';
$string['task_cleanup_audit'] = 'Limpar execuções expiradas do log de auditoria';
$string['unsavedchange'] = 'Alteração não salva.';
$string['unsavedleave'] = 'As alterações em {$a} grupo(s) ainda não foram salvas. Sair desta página e descartá-las?';
$string['unsavedleavebutton'] = 'Sair e descartar';
$string['unsavedtitle'] = 'Alterações não salvas';
$string['useseats'] = 'Respeitar o campo "{$a}" dos grupos';
$string['useseats_help'] = 'Se o valor de "{$a}" de cada grupo limita quantos participantes ele recebe.

* Marcado: um grupo recebe participantes até que seus membros, contando os que já tem, cheguem a esse número mais o overbooking. Quem não cabe em nenhum grupo fica sem grupo, e a pré-visualização informa quantos são.
* Desmarcado: o número é ignorado e todos são distribuídos.

Quando usar cada uma:

* Grupos que se reúnem em salas ou laboratórios de tamanhos diferentes: marcado.
* Grupos on-line, em que só importa o tamanho parecido: desmarcado.

**Exemplo**: um grupo com "{$a}" 30 e 12 membros recebe no máximo mais 18.

Grupos sem valor não têm limite.';
$string['warningapart'] = '"{$a->value}" ({$a->field}) tem mais participantes do que grupos disponíveis; {$a->count} alocações repetem o valor dentro de um grupo.';
$string['warningaparterased'] = 'Um valor de "{$a->field}" que já foi removido do registro tinha mais participantes do que grupos disponíveis; {$a->count} alocações o repetem dentro de um grupo.';
$string['warningaparterasedone'] = 'Um valor de "{$a->field}" que já foi removido do registro tinha mais participantes do que grupos disponíveis; 1 alocação o repete dentro de um grupo.';
$string['warningapartmasked'] = 'Um valor de "{$a}" tem mais participantes do que grupos disponíveis, então algumas alocações o repetem dentro de um grupo.';
$string['warningapartone'] = '"{$a->value}" ({$a->field}) tem mais participantes do que grupos disponíveis; 1 alocação repete o valor dentro de um grupo.';
$string['warningcommslow'] = 'O subsistema de comunicação está ativo: cada participação dispara uma sincronização de sala, então a aplicação pode demorar bem mais.';
$string['warningcontradiction'] = 'Regras de manter juntos e manter separados atingiram os mesmos participantes; a regra mais prioritária, sobre "{$a->field}", prevaleceu em {$a->count} caso(s).';
$string['warningcontradictionmasked'] = 'Regras de manter juntos e manter separados vincularam os mesmos participantes; a regra de maior prioridade, em "{$a}", prevaleceu.';
$string['warningnearestnoarrival'] = '{$a->count} participantes moram a mais de {$a->far} km de todos os grupos, sem um ponto de chegada localizado de onde medir, e foram alocados pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestnoarrivalmasked'] = 'Alguns participantes moram longe de todos os grupos na regra sobre "{$a}" e foram alocados pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestnoarrivalone'] = '1 participante mora a mais de {$a->far} km de todos os grupos, sem um ponto de chegada localizado de onde medir, e foi alocado pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestnogroup'] = '{$a->count} grupos selecionados não têm endereço localizado: pela regra sobre "{$a->field}", só são usados quando os outros estão cheios.';
$string['warningnearestnogroupmasked'] = 'Alguns grupos selecionados não têm endereço localizado: pela regra sobre "{$a}", só são usados quando os outros estão cheios.';
$string['warningnearestnogroupone'] = '1 grupo selecionado não tem endereço localizado: pela regra sobre "{$a->field}", só é usado quando os outros estão cheios.';
$string['warningnearestnolocation'] = '{$a->count} participantes não têm localização conhecida em "{$a->field}" e foram alocados pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestnolocationmasked'] = 'Alguns participantes não têm localização conhecida em "{$a}" e foram alocados pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestnolocationone'] = '1 participante não tem localização conhecida em "{$a->field}" e foi alocado pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestunmeasured'] = '{$a->count} participantes não puderam ser medidos a partir de "{$a->field}" e foram alocados pelas outras regras e pelo tamanho dos grupos.';
$string['warningnearestunmeasuredone'] = '1 participante não pôde ser medido a partir de "{$a->field}" e foi alocado pelas outras regras e pelo tamanho dos grupos.';
$string['warningnograde'] = '{$a->count} participantes não têm nota em "{$a->field}"; foram alocados por último e não entram nas médias.';
$string['warningnogrademasked'] = 'Alguns participantes não têm nota em "{$a}"; foram alocados por último e não entram nas médias.';
$string['warningnogradeone'] = '1 participante não tem nota em "{$a->field}"; foi alocado por último e não entra nas médias.';
$string['warningnoseats'] = '{$a->count} grupos selecionados não declaram valor em "{$a->field}" e são tratados como sem limite.';
$string['warningnovalue'] = '{$a->count} participantes não têm valor em "{$a->field}" e foram alocados sem a regra de afinidade.';
$string['warningnovaluemasked'] = 'Alguns participantes não têm valor em "{$a}" e foram alocados sem a regra de afinidade.';
$string['warningnovalueone'] = '1 participante não tem valor em "{$a->field}" e foi alocado sem a regra de afinidade.';
$string['warningsplit'] = 'Participantes com "{$a->value}" não couberam em um único grupo e foram divididos entre {$a->count} grupos.';
$string['warningspliterased'] = 'Participantes com um valor que já foi removido do registro não couberam em um único grupo e foram divididos entre {$a} grupos.';
$string['warningsuitedassumed'] = '{$a->count} participantes não têm resposta em "{$a->field}" e foram tratados como quem deveria ir para {$a->groups}.';
$string['warningsuitedassumedmasked'] = 'Alguns participantes não têm resposta em "{$a}", e a regra foi aplicada a eles também.';
$string['warningsuitedassumedone'] = '1 participante não tem resposta em "{$a->field}" e foi tratado como quem deveria ir para {$a->groups}.';
$string['warningsuitedmust'] = '{$a->count} participantes ficam sem grupo: precisam ir para {$a->groups}, e nenhum grupo permitido pelas regras tinha lugar.';
$string['warningsuitedmustmasked'] = 'Alguns participantes ficam sem grupo por causa da regra sobre "{$a}".';
$string['warningsuitedmustone'] = '1 participante fica sem grupo: precisa ir para {$a->groups}, e nenhum grupo permitido pelas regras tinha lugar.';
$string['warningunassigned'] = '{$a} participantes não puderam ser alocados em nenhum grupo. Verifique as vagas e o overbooking, e se eles já pertencem aos grupos selecionados.';
$string['warningunsuited'] = '{$a->count} participantes que deveriam ir para {$a->groups} foram para outros grupos, por falta de lugar ou por causa de uma regra acima.';
$string['warningunsuitedmasked'] = 'Alguns participantes ficaram fora dos grupos que a regra sobre "{$a}" pede.';
$string['warningunsuitedone'] = '1 participante que deveria ir para {$a->groups} foi para outro grupo, por falta de lugar ou por causa de uma regra acima.';
$string['wasname'] = 'Era: {$a}';
